<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\TenantLifecycle;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('tenant:delete {subdomain}')]
#[Description('Delete a tenant so no one can enter it. It can be restored until it is purged')]
class DeleteTenantCommand extends ChangeTenantCommand
{
    public function __construct(private readonly TenantLifecycle $lifecycle)
    {
        parent::__construct();
    }

    protected function change(Tenant $tenant): string
    {
        $this->lifecycle->delete($tenant);

        return "{$tenant->subdomain} is deleted. tenant:restore brings it back.";
    }
}
