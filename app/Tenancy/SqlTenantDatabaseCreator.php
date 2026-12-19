<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Creates tenant databases with SQL on the landlord connection, as the app's own
 * database role (which needs CREATEDB).
 */
final class SqlTenantDatabaseCreator implements TenantDatabaseCreator
{
    public function exists(string $database): bool
    {
        return $this->connection()->selectOne('select 1 from pg_database where datname = ?', [$database]) !== null;
    }

    public function create(string $database): void
    {
        $this->connection()->statement('create database '.$this->quote($database));
    }

    public function drop(string $database): void
    {
        DB::purge('tenant');

        $this->connection()->statement('drop database if exists '.$this->quote($database).' with (force)');
    }

    /** @return list<string> */
    public function namesStartingWith(string $prefix): array
    {
        return array_values(array_map(
            fn (stdClass $row): string => $row->datname,
            $this->connection()->select(
                'select datname from pg_database where left(datname, ?) = ? order by datname',
                [mb_strlen($prefix), $prefix],
            ),
        ));
    }

    private function connection(): Connection
    {
        return DB::connection('landlord');
    }

    private function quote(string $database): string
    {
        return '"'.str_replace('"', '""', $database).'"';
    }
}
