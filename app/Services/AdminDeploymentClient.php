<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final class AdminDeploymentClient
{
    public function start(string $target = 'full'): array
    {
        $allowedTargets = ['full', 'website', 'workers', 'worker', 'worker_pi', 'worker_general', 'worker_ore', 'worker_npc_price', 'worker_4', 'worker_pi_market', 'scheduler', 'discord_bot'];
        if (!in_array($target, $allowedTargets, true)) {
            throw new RuntimeException('Invalid deployment target.');
        }

        return $this->request('start ' . $target);
    }

    public function status(?string $runId = null): array
    {
        if ($runId !== null && !preg_match('/^[0-9]{8}T[0-9]{6}Z-[0-9]+$/', $runId)) {
            throw new RuntimeException('Invalid deployment status request.');
        }

        return $this->request($runId === null ? 'status latest' : 'status ' . $runId);
    }

    private function request(string $remoteCommand): array
    {
        $host = (string) config('services.deploy.ssh_host', '');
        $user = (string) config('services.deploy.ssh_user', '');
        $port = filter_var(config('services.deploy.ssh_port'), FILTER_VALIDATE_INT);
        $privateKey = base64_decode((string) config('services.deploy.ssh_private_key_b64', ''), true);
        $knownHosts = base64_decode((string) config('services.deploy.ssh_known_hosts_b64', ''), true);

        if (!preg_match('/^[A-Za-z0-9.-]+$/', $host)
            || !preg_match('/^[A-Za-z0-9._-]+$/', $user)
            || $port === false || $port < 1 || $port > 65535
            || !$privateKey || !$knownHosts) {
            throw new RuntimeException('The deploy button SSH access is not configured. Run the normal deployment script on the server to configure it.');
        }

        $temporaryDirectory = storage_path('framework/cache/deploy-ssh-' . bin2hex(random_bytes(8)));
        if (!mkdir($temporaryDirectory, 0700, true)) {
            throw new RuntimeException('Could not prepare a temporary secure SSH connection.');
        }

        $keyPath = $temporaryDirectory . '/id_ed25519';
        $knownHostsPath = $temporaryDirectory . '/known_hosts';

        try {
            if (file_put_contents($keyPath, $privateKey, LOCK_EX) === false
                || file_put_contents($knownHostsPath, $knownHosts, LOCK_EX) === false) {
                throw new RuntimeException('Could not prepare the secure SSH connection files.');
            }
            chmod($keyPath, 0600);
            chmod($knownHostsPath, 0600);

            $process = Process::timeout(15)->run([
                '/usr/bin/ssh',
                '-F', '/dev/null',
                '-i', $keyPath,
                '-o', 'BatchMode=yes',
                '-o', 'IdentitiesOnly=yes',
                '-o', 'StrictHostKeyChecking=yes',
                '-o', 'UserKnownHostsFile=' . $knownHostsPath,
                '-o', 'ConnectTimeout=8',
                '-o', 'ServerAliveInterval=5',
                '-o', 'ServerAliveCountMax=1',
                '-p', (string) $port,
                $user . '@' . $host,
                $remoteCommand,
            ]);

            if (!$process->successful()) {
                $detail = trim($process->errorOutput() ?: $process->output());
                throw new RuntimeException($detail !== ''
                    ? 'The deployment server did not accept the SSH request: ' . mb_substr($detail, 0, 500)
                    : 'The deployment server did not accept the SSH request.');
            }

            return $this->parseResponse($process->output());
        } catch (RuntimeException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new RuntimeException('Could not connect to the deployment server over SSH.');
        } finally {
            @unlink($keyPath);
            @unlink($knownHostsPath);
            @rmdir($temporaryDirectory);
        }
    }

    private function parseResponse(string $response): array
    {
        $data = [];
        foreach (preg_split('/\r?\n/', trim($response)) as $line) {
            if (str_contains($line, '=')) {
                [$key, $value] = explode('=', $line, 2);
                $data[$key] = $value;
            }
        }

        if (isset($data['ERROR'])) {
            throw new RuntimeException($data['ERROR']);
        }

        $runId = $data['RUN'] ?? '';
        if ($runId !== '' && !preg_match('/^[0-9]{8}T[0-9]{6}Z-[0-9]+$/', $runId)) {
            throw new RuntimeException('The deployment server returned an invalid run identifier.');
        }

        $state = $data['STATE'] ?? '';
        if (!in_array($state, ['idle', 'running', 'succeeded', 'failed'], true)) {
            throw new RuntimeException('The deployment server returned an invalid status.');
        }

        $log = base64_decode($data['LOG'] ?? '', true);
        $log = $log === false ? '' : $log;
        if (!mb_check_encoding($log, 'UTF-8')) {
            $log = iconv('UTF-8', 'UTF-8//IGNORE', $log) ?: '';
        }

        return [
            'run_id' => $runId !== '' ? $runId : null,
            'state' => $state,
            'log' => mb_substr($log, -20000),
        ];
    }
}
