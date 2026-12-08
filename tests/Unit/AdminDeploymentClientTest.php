<?php

namespace Tests\Unit;

use App\Services\AdminDeploymentClient;
use RuntimeException;
use Tests\TestCase;

class AdminDeploymentClientTest extends TestCase
{
    public function test_it_refuses_to_start_when_the_restricted_ssh_connection_is_not_configured(): void
    {
        config([
            'services.deploy.ssh_host' => null,
            'services.deploy.ssh_user' => null,
            'services.deploy.ssh_port' => 22,
            'services.deploy.ssh_private_key_b64' => null,
            'services.deploy.ssh_known_hosts_b64' => null,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The deploy button SSH access is not configured.');

        app(AdminDeploymentClient::class)->start();
    }

    public function test_it_rejects_unknown_deployment_targets_before_connecting_over_ssh(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid deployment target.');

        app(AdminDeploymentClient::class)->start('rm -rf /');
    }

    public function test_it_rejects_user_supplied_run_ids_before_connecting_over_ssh(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid deployment status request.');

        app(AdminDeploymentClient::class)->status('status latest; whoami');
    }
}
