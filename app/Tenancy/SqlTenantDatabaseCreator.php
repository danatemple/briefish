<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * Creates tenant databases with SQL on the landlord connection, as the app's own
 * database role (which needs CREATEDB).
 */
final class SqlTenantDatabaseCreator implements TenantDatabaseCreator
{
    private const string INSUFFICIENT_PRIVILEGE = '42501';

    public function exists(string $database): bool
    {
        return $this->connection()->selectOne('select 1 from pg_database where datname = ?', [$database]) !== null;
    }

    public function create(string $database): void
    {
        $this->connection()->statement('create database '.$this->quote($database));
    }

    /**
     * FORCE ends other sessions, but refuses to end ones our role may not signal, such as
     * an autovacuum worker that has just started on a new database. Those finish quickly,
     * so the drop is retried.
     */
    public function drop(string $database): void
    {
        DB::purge('tenant');

        retry(
            5,
            fn () => $this->connection()->statement('drop database if exists '.$this->quote($database).' with (force)'),
            200,
            fn (Throwable $exception): bool => $exception instanceof QueryException && $exception->getCode() === self::INSUFFICIENT_PRIVILEGE,
        );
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
