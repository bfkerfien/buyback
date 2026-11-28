<?php

namespace App\Services\Eve;

use App\Models\EveCharacter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class IncomingCharacterContractNotifier
{
    private const TARGET_CHARACTER_NAME = 'My Eve Online';
    private const CONTRACT_SCOPE = 'esi-contracts.read_character_contracts.v1';
    private const BASELINE_COMPLETE_KEY = 'discord_contract_baseline_complete';

    /**
     * Poll the personal-character contracts endpoint and notify Discord about
     * new contracts assigned to or accepted by My Eve Online.
     *
     * @return array{status:string,message:string,checked?:int,notified?:int,failed?:int}
     */
    public function poll(): array
    {
        $pollMetrics = [
            'pages' => 0,
            'contracts_returned' => 0,
            'incoming_contracts' => 0,
            'notified' => 0,
            'failed' => 0,
        ];
        $webhook = (string) config('services.discord.contract_webhook');

        if ($webhook === '') {
            $this->recordPollStatus('disabled', $pollMetrics);
            return ['status' => 'disabled', 'message' => 'Discord contract notifications are not configured in application config.'];
        }

        $character = EveCharacter::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(self::TARGET_CHARACTER_NAME)])
            ->first();

        if (!$character) {
            $this->recordPollStatus('missing_character', $pollMetrics);
            return ['status' => 'missing_character', 'message' => 'Link the personal EVE character named My Eve Online to Buyback before enabling notifications.'];
        }

        $scopes = $character->scopes ?? [];
        if (is_string($scopes)) {
            $scopes = preg_split('/\s+/', $scopes, -1, PREG_SPLIT_NO_EMPTY);
        }

        if (!is_array($scopes) || !in_array(self::CONTRACT_SCOPE, $scopes, true)) {
            $this->recordPollStatus('reauthorize', $pollMetrics);
            return ['status' => 'reauthorize', 'message' => 'My Eve Online must be re-authorized with esi-contracts.read_character_contracts.v1.'];
        }

        try {
            $token = $this->validAccessToken($character);
            $http = Http::withToken($token)
                ->withHeaders([
                    'User-Agent' => config('buyback.eve_user_agent'),
                    'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
                ])
                ->acceptJson()
                ->timeout(25)
                ->retry(2, 500);

            $incoming = [];
            $pages = 1;
            $characterId = (int) $character->eve_character_id;

            for ($page = 1; $page <= $pages; $page++) {
                $response = $http->get(
                    'https://esi.evetech.net/latest/characters/' . $characterId . '/contracts/',
                    ['page' => $page]
                )->throw();

                $pollMetrics['pages']++;
                $contracts = $response->json() ?? [];
                $pollMetrics['contracts_returned'] += count($contracts);
                $pages = min(100, max(1, (int) $response->header('X-Pages', 1)));

                foreach ($contracts as $contract) {
                    $assigneeId = (int) ($contract['assignee_id'] ?? 0);
                    $acceptorId = (int) ($contract['acceptor_id'] ?? 0);
                    $issuerId = (int) ($contract['issuer_id'] ?? 0);

                    // This personal endpoint includes contracts issued by this
                    // character. Only incoming assignments/acceptances qualify.
                    if (
                        ($assigneeId !== $characterId && $acceptorId !== $characterId)
                        || $issuerId === $characterId
                    ) {
                        continue;
                    }

                    $incoming[] = $contract;
                }
            }

            $pollMetrics['incoming_contracts'] = count($incoming);

            $issuerIds = array_values(array_unique(array_filter(array_map(
                fn (array $contract) => (int) ($contract['issuer_id'] ?? 0),
                $incoming
            ))));
            $issuerNames = $this->resolveNames($issuerIds);

            // The first successful poll after deployment
            // records existing contracts as history, without sending a burst.
            $baselineComplete = DB::table('buyback_system_status')
                ->where('status_key', self::BASELINE_COMPLETE_KEY)
                ->exists();

            if (!$baselineComplete) {
                foreach ($incoming as $contract) {
                    $contractId = (int) ($contract['contract_id'] ?? 0);
                    if ($contractId < 1) {
                        continue;
                    }

                    $exists = DB::table('eve_contract_notification_logs')
                        ->where('eve_character_id', $character->id)
                        ->where('contract_id', $contractId)
                        ->exists();

                    if (!$exists) {
                        $issuedAt = !empty($contract['date_issued'])
                            ? Carbon::parse($contract['date_issued'])
                            : null;

                        DB::table('eve_contract_notification_logs')->insert([
                            'eve_character_id' => $character->id,
                            'contract_id' => $contractId,
                            'issuer_id' => (int) ($contract['issuer_id'] ?? 0) ?: null,
                            'contract_type' => $contract['type'] ?? null,
                            'contract_status' => $contract['status'] ?? null,
                            'date_issued' => $issuedAt,
                            'notification_status' => 'ignored',
                            'contract_data' => json_encode($contract, JSON_THROW_ON_ERROR),
                            'first_seen_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                DB::table('buyback_system_status')->updateOrInsert(
                    ['status_key' => self::BASELINE_COMPLETE_KEY],
                    ['status_value' => now()->toIso8601String(), 'created_at' => now(), 'updated_at' => now()]
                );

                $this->recordPollStatus('baseline', $pollMetrics);

                return [
                    'status' => 'ok',
                    'message' => 'Initial contract baseline saved for My Eve Online. Future newly appearing incoming contracts will be sent to Discord.',
                    'checked' => count($incoming),
                    'notified' => 0,
                    'failed' => 0,
                ];
            }

            $notified = 0;
            $failed = 0;

            foreach ($incoming as $contract) {
                $contractId = (int) ($contract['contract_id'] ?? 0);
                if ($contractId < 1) {
                    continue;
                }

                $existing = DB::table('eve_contract_notification_logs')
                    ->where('eve_character_id', $character->id)
                    ->where('contract_id', $contractId)
                    ->first();

                // Never repeat successful deliveries or baseline records.
                // Pending/failed deliveries are retried on a later poll.
                if ($existing && in_array($existing->notification_status, ['sent', 'ignored'], true)) {
                    continue;
                }

                $issuedAt = !empty($contract['date_issued'])
                    ? Carbon::parse($contract['date_issued'])
                    : null;
                $contractData = json_encode($contract, JSON_THROW_ON_ERROR);

                if (!$existing) {
                    DB::table('eve_contract_notification_logs')->insert([
                        'eve_character_id' => $character->id,
                        'contract_id' => $contractId,
                        'issuer_id' => (int) ($contract['issuer_id'] ?? 0) ?: null,
                        'contract_type' => $contract['type'] ?? null,
                        'contract_status' => $contract['status'] ?? null,
                        'date_issued' => $issuedAt,
                        'notification_status' => 'pending',
                        'contract_data' => $contractData,
                        'first_seen_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('eve_contract_notification_logs')
                        ->where('id', $existing->id)
                        ->update([
                            'notification_status' => 'pending',
                            'contract_status' => $contract['status'] ?? null,
                            'contract_data' => $contractData,
                            'last_error' => null,
                            'updated_at' => now(),
                        ]);
                }

                $issuerId = (int) ($contract['issuer_id'] ?? 0);
                $issuerName = $issuerNames[$issuerId] ?? ('EVE entity #' . $issuerId);

                try {
                    $this->sendDiscordNotification($webhook, $character, $contract, $issuerName);

                    DB::table('eve_contract_notification_logs')
                        ->where('eve_character_id', $character->id)
                        ->where('contract_id', $contractId)
                        ->update([
                            'notification_status' => 'sent',
                            'notified_at' => now(),
                            'last_error' => null,
                            'updated_at' => now(),
                        ]);

                    $notified++;
                } catch (Throwable $exception) {
                    Log::warning('Discord contract webhook delivery failed.', [
                        'contract_id' => $contractId,
                        'exception' => class_basename($exception),
                    ]);

                    DB::table('eve_contract_notification_logs')
                        ->where('eve_character_id', $character->id)
                        ->where('contract_id', $contractId)
                        ->update([
                            'notification_status' => 'failed',
                            'last_error' => 'Discord delivery failed (' . class_basename($exception) . ').',
                            'updated_at' => now(),
                        ]);

                    $failed++;
                }
            }

            $pollMetrics['notified'] = $notified;
            $pollMetrics['failed'] = $failed;
            $this->recordPollStatus($failed > 0 ? 'partial' : 'ok', $pollMetrics);

            return [
                'status' => $failed > 0 ? 'partial' : 'ok',
                'message' => 'Checked ' . count($incoming) . ' incoming personal contract(s); sent ' . $notified . ' Discord notification(s); ' . $failed . ' failed.',
                'checked' => count($incoming),
                'notified' => $notified,
                'failed' => $failed,
            ];
        } catch (Throwable $exception) {
            report($exception);
            $this->recordPollStatus('error', $pollMetrics, $exception);
            return ['status' => 'error', 'message' => 'EVE incoming-contract polling failed: ' . $exception->getMessage()];
        }
    }

    /**
     * Persist non-sensitive polling diagnostics so scheduled runs remain inspectable.
     *
     * @param array<string,int> $metrics
     */
    private function recordPollStatus(string $outcome, array $metrics, ?Throwable $exception = null): void
    {
        try {
            DB::table('buyback_system_status')->updateOrInsert(
                ['status_key' => 'discord_contract_poll_last'],
                [
                    'status_value' => json_encode([
                        'checked_at' => now()->toIso8601String(),
                        'outcome' => $outcome,
                        ...$metrics,
                        'error_class' => $exception ? class_basename($exception) : null,
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        } catch (Throwable $loggingException) {
            Log::warning('Failed to persist EVE contract polling diagnostics.', [
                'exception' => class_basename($loggingException),
            ]);
        }
    }

    private function sendDiscordNotification(string $webhook, EveCharacter $character, array $contract, string $issuerName): void
    {
        $fields = [
            ['name' => 'Character', 'value' => $character->name, 'inline' => true],
            ['name' => 'Issuer', 'value' => mb_substr($issuerName, 0, 200), 'inline' => true],
            ['name' => 'Contract type', 'value' => ucfirst(str_replace('_', ' ', (string) ($contract['type'] ?? 'unknown'))), 'inline' => true],
            ['name' => 'Status', 'value' => ucfirst(str_replace('_', ' ', (string) ($contract['status'] ?? 'unknown'))), 'inline' => true],
            ['name' => 'Contract ID', 'value' => (string) ($contract['contract_id'] ?? 'Unknown'), 'inline' => true],
            ['name' => 'Expires', 'value' => $this->formatDate($contract['date_expired'] ?? null), 'inline' => true],
            ['name' => 'Price', 'value' => $this->formatIsk($contract['price'] ?? 0), 'inline' => true],
            ['name' => 'Reward', 'value' => $this->formatIsk($contract['reward'] ?? 0), 'inline' => true],
            ['name' => 'Collateral', 'value' => $this->formatIsk($contract['collateral'] ?? 0), 'inline' => true],
        ];

        if (isset($contract['buyout']) && (float) $contract['buyout'] > 0) {
            $fields[] = ['name' => 'Buyout', 'value' => $this->formatIsk($contract['buyout']), 'inline' => true];
        }

        $description = trim((string) ($contract['title'] ?? ''));
        $details = trim((string) ($contract['description'] ?? ''));
        if ($details !== '') {
            $description .= ($description !== '' ? "\n" : '') . $details;
        }
        if ($description === '') {
            $description = 'A new personal EVE contract was assigned to My Eve Online.';
        }

        Http::asJson()->withoutRedirecting()->timeout(10)->post($webhook, [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [[
                'title' => 'New EVE Contract Received',
                'description' => mb_substr($description, 0, 3500),
                'color' => 0x62D9E9,
                'fields' => $fields,
                'timestamp' => now()->toIso8601String(),
                'footer' => ['text' => 'EveBuyback · Personal character contracts'],
            ]],
        ])->throw();
    }

    private function formatIsk(mixed $value): string
    {
        return number_format((float) $value, 2) . ' ISK';
    }

    private function formatDate(mixed $value): string
    {
        if (!$value) {
            return 'Not provided';
        }

        try {
            return Carbon::parse($value)->timezone(config('app.timezone'))->format('M j, Y g:i A T');
        } catch (Throwable) {
            return (string) $value;
        }
    }

    /**
     * @param array<int,int> $ids
     * @return array<int,string>
     */
    private function resolveNames(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        try {
            $rows = Http::withHeaders([
                'User-Agent' => config('buyback.eve_user_agent'),
                'X-Compatibility-Date' => config('buyback.esi_compatibility_date'),
            ])->acceptJson()->timeout(10)
                ->post('https://esi.evetech.net/latest/universe/names/', $ids)
                ->throw()
                ->json();

            $names = [];
            foreach ($rows ?? [] as $row) {
                if (isset($row['id'], $row['name'])) {
                    $names[(int) $row['id']] = (string) $row['name'];
                }
            }

            return $names;
        } catch (Throwable $exception) {
            report($exception);
            return [];
        }
    }

    private function validAccessToken(EveCharacter $character): string
    {
        if ($character->access_token && $character->token_expires_at && $character->token_expires_at->isFuture()) {
            return $character->access_token;
        }

        if (!$character->refresh_token) {
            throw new RuntimeException('My Eve Online must be re-authorized through EVE SSO.');
        }

        $clientId = (string) config('services.eve.client_id');
        $clientSecret = (string) config('services.eve.client_secret');
        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('EVE SSO client credentials are not configured.');
        }

        $response = Http::asForm()
            ->withBasicAuth($clientId, $clientSecret)
            ->post('https://login.eveonline.com/v2/oauth/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $character->refresh_token,
            ])->throw()->json();

        $character->forceFill([
            'access_token' => $response['access_token'],
            'refresh_token' => $response['refresh_token'] ?? $character->refresh_token,
            'token_expires_at' => now()->addSeconds((int) ($response['expires_in'] ?? 1200)),
        ])->save();

        return (string) $response['access_token'];
    }
}
