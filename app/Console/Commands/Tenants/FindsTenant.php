<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Models\Tenant;
use Illuminate\Console\Command;

/** @mixin Command */
trait FindsTenant
{
    private function findTenant(bool $withTrashed = false): ?Tenant
    {
        $subdomain = $this->argument('subdomain');
        $tenant = Tenant::withTrashed()->where('subdomain', strtolower(trim($subdomain)))->first();

        if ($tenant === null || ($tenant->trashed() && ! $withTrashed)) {
            $this->components->error('No tenant has that subdomain.');

            return null;
        }

        return $tenant;
    }
}
