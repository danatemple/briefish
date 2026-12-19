<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;

final class TenantChannel
{
    /** A broadcast channel name scoped to the current tenant: `tenant.<id>.<name>`. */
    public static function name(string $name): string
    {
        $tenant = Tenant::current() ?? throw new NoCurrentTenant('A tenant broadcast channel needs a current tenant.');

        return "tenant.{$tenant->id}.{$name}";
    }
}
