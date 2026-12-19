<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Tenant;
use App\Tenancy\Provisioning\TenantProvisioner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\Multitenancy\Jobs\NotTenantAware;

class ProvisionTenant implements NotTenantAware, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Tenant $tenant) {}

    public function handle(TenantProvisioner $provisioner): void
    {
        $provisioner->provision($this->tenant);
    }
}
