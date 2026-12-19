<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Tenancy\TenantMigrations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tenants:status')]
#[Description('List the migrations each provisioned tenant has still to run')]
class TenantsStatusCommand extends Command
{
    public function handle(TenantMigrations $migrations): int
    {
        $rows = [];

        foreach (MigrateTenantsCommand::provisionedTenants()->get() as $tenant) {
            $pending = $migrations->pending($tenant);
            $rows[] = [$tenant->subdomain, $pending === [] ? 'up to date' : implode("\n", $pending)];
        }

        $this->table(['Tenant', 'Pending migrations'], $rows);

        return self::SUCCESS;
    }
}
