<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Console\Command;

/** @mixin Command */
trait ReportsProvisioning
{
    private function reportProvisioning(Tenant $tenant): int
    {
        if ($tenant->status === TenantStatus::Failed) {
            $this->components->error("Provisioning {$tenant->subdomain} failed: {$tenant->provisioning_error}");

            return self::FAILURE;
        }

        $this->components->info("{$tenant->subdomain} is {$tenant->status->value}.");

        return self::SUCCESS;
    }
}
