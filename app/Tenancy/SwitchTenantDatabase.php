<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Multitenancy\Tasks\SwitchTenantDatabaseTask;

class SwitchTenantDatabase extends SwitchTenantDatabaseTask
{
    public function forgetCurrent(): void
    {
        self::refuseConnectionsWithoutTenant(config()->string('multitenancy.tenant_database_connection_name'));
    }

    /**
     * With no database name, Postgres falls back to a database named after the role,
     * which may exist. Refuse to connect at all instead.
     */
    public static function refuseConnectionsWithoutTenant(string $connection): void
    {
        config(["database.connections.{$connection}.database" => null]);

        DB::extend($connection, function () use ($connection): never {
            throw NoCurrentTenant::forConnection($connection);
        });

        DB::purge($connection);

        Model::setConnectionResolver(app('db'));
    }
}
