<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\TenantLifecycle;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('tenant:restore {subdomain}')]
#[Description('Restore a deleted tenant with the status it had before')]
class RestoreTenantCommand extends ChangeTenantCommand
{
    protected bool $findsDeletedTenants = true;

    public function __construct(private readonly TenantLifecycle $lifecycle)
    {
        parent::__construct();
    }

    protected function change(Tenant $tenant): string
    {
        $this->lifecycle->restore($tenant);

        return "{$tenant->subdomain} is restored and {$tenant->status->value}.";
    }
}
