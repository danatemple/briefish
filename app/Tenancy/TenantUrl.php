<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;

final class TenantUrl
{
    public static function home(Tenant $tenant): string
    {
        return route('tenant.home', ['tenant' => $tenant->subdomain]);
    }

    /** The subdomain of a URL on one of our tenant domains, or null for any other URL. */
    public static function subdomainOf(string $host): ?string
    {
        $apex = preg_quote(config()->string('tenancy.apex_domain'), '/');

        return preg_match('/^([a-z0-9-]+)\.'.$apex.'$/', strtolower($host), $match) === 1 ? $match[1] : null;
    }
}
