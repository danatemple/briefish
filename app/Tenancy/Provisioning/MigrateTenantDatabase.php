<?php

declare(strict_types=1);

namespace App\Tenancy\Provisioning;

use App\Models\Tenant;
use App\Tenancy\TenantMigrations;

final class MigrateTenantDatabase implements ProvisioningStep
{
    public function __construct(private readonly TenantMigrations $migrations) {}

    public function run(Tenant $tenant): void
    {
        $this->migrations->run($tenant);
    }
}
