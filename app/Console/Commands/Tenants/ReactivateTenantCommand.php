<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\TenantLifecycle;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('tenant:reactivate {subdomain}')]
#[Description('Let members enter a deactivated tenant again')]
class ReactivateTenantCommand extends ChangeTenantCommand
{
    public function __construct(private readonly TenantLifecycle $lifecycle)
    {
        parent::__construct();
    }

    protected function change(Tenant $tenant): string
    {
        $this->lifecycle->reactivate($tenant);

        return "{$tenant->subdomain} is active again.";
    }
}
