<?php

declare(strict_types=1);

namespace App\Tenancy\Provisioning;

use App\Models\Tenant;

/**
 * One step of provisioning. Each step must be safe to run again after it, or a later
 * step, has failed.
 */
interface ProvisioningStep
{
    public function run(Tenant $tenant): void;
}
