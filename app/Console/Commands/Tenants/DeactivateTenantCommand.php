<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\TenantLifecycle;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('tenant:deactivate {subdomain}')]
#[Description('Stop members from entering a tenant, keeping its data')]
class DeactivateTenantCommand extends ChangeTenantCommand
{
    public function __construct(private readonly TenantLifecycle $lifecycle)
    {
        parent::__construct();
    }

    protected function change(Tenant $tenant): string
    {
        $this->lifecycle->deactivate($tenant);

        return "{$tenant->subdomain} is deactivated.";
    }
}
