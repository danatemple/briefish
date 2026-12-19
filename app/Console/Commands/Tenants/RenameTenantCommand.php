<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\TenantLifecycle;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('tenant:rename {subdomain} {name}')]
#[Description('Change the display name of a tenant, not its subdomain')]
class RenameTenantCommand extends ChangeTenantCommand
{
    public function __construct(private readonly TenantLifecycle $lifecycle)
    {
        parent::__construct();
    }

    protected function change(Tenant $tenant): string
    {
        $this->lifecycle->rename($tenant, $this->argument('name'));

        return "{$tenant->subdomain} is now called {$tenant->name}.";
    }
}
