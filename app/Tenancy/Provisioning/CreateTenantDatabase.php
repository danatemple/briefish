<?php

declare(strict_types=1);

namespace App\Tenancy\Provisioning;

use App\Models\Tenant;
use App\Tenancy\TenantDatabaseCreator;

final class CreateTenantDatabase implements ProvisioningStep
{
    public function __construct(private readonly TenantDatabaseCreator $databases) {}

    public function run(Tenant $tenant): void
    {
        if (! $this->databases->exists($tenant->database)) {
            $this->databases->create($tenant->database);
        }
    }
}
