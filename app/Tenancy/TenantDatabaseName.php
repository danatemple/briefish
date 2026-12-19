<?php

declare(strict_types=1);

namespace App\Tenancy;

final class TenantDatabaseName
{
    public static function for(string $subdomain): string
    {
        return config()->string('tenancy.database_prefix').'tenant_'.$subdomain;
    }
}
