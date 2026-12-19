<?php

declare(strict_types=1);

namespace App\Tenancy;

use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\SwitchTenantTask;
use Spatie\Permission\PermissionRegistrar;

/**
 * The permission registrar keeps the roles and permissions it has loaded in memory, so
 * they are dropped on every switch. Its cache entry is kept apart per tenant by
 * TenantCache's prefix, which is why this task must run after that one.
 */
final class TenantPermissionCache implements SwitchTenantTask
{
    public function makeCurrent(IsTenant $tenant): void
    {
        app(PermissionRegistrar::class)->initializeCache();
    }

    public function forgetCurrent(): void
    {
        app(PermissionRegistrar::class)->initializeCache();
    }
}
