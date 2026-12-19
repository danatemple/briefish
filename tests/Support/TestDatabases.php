<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Tenancy\SqlTenantDatabaseCreator;
use Database\Seeders\BaseWorldSeeder;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\ParallelTesting;
use stdClass;

/**
 * Builds the landlord and the fixed tenant databases once per test process, snapshots
 * their rows, and restores any database a test wrote to before the next test runs.
 *
 * Per-test transactions can't be used: switching tenant purges the tenant connection,
 * which drops its open transaction, and later writes would then persist.
 */
final class TestDatabases
{
    /** The tenants the base seed provisions. Any other tenant database a test creates is dropped after it. */
    public const array TENANTS = ['template', 'acme', 'zenith'];

    private const string RESTORE_CONNECTION = 'test_restore';

    private static bool $prepared = false;

    /** @var array<string, array{order: list<string>, rows: array<string, list<array<string, mixed>>>}> */
    private static array $snapshots = [];

    /** @var array<string, true> */
    private static array $dirty = [];

    public static function prefix(): string
    {
        $base = getenv('TENANT_DATABASE_PREFIX') ?: 'briefish_test_';
        $token = ParallelTesting::token();

        return $token === false ? $base : rtrim($base, '_').$token.'_';
    }

    public static function setUp(): void
    {
        self::configure();

        if (! self::$prepared) {
            self::prepare();
            self::$prepared = true;
        } else {
            self::restoreDirty();
        }

        Event::listen(function (QueryExecuted $query): void {
            if (! str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
                self::$dirty[$query->connection->getDatabaseName()] = true;
            }
        });
    }

    public static function tenantDatabase(string $subdomain): string
    {
        return self::prefix().'tenant_'.$subdomain;
    }

    private static function configure(): void
    {
        $landlord = self::prefix().'landlord';

        config([
            'database.connections.landlord.database' => $landlord,
            'tenancy.database_prefix' => self::prefix(),
            'tenancy.migration_paths' => ['database/migrations/tenant', 'tests/Fixtures/migrations/tenant'],
            'database.connections.'.self::RESTORE_CONNECTION => config('database.connections.landlord'),
        ]);

        DB::purge('landlord');
    }

    private static function prepare(): void
    {
        self::createDatabaseIfMissing(self::prefix().'landlord', via: 'postgres');
        self::dropTenantDatabasesExcept([]);

        Artisan::call('migrate:fresh', ['--database' => 'landlord', '--force' => true]);
        Artisan::call('db:seed', ['--class' => BaseWorldSeeder::class, '--force' => true]);

        foreach (self::databases() as $database) {
            self::$snapshots[$database] = self::snapshot(self::connectionTo($database));
        }

        self::$dirty = [];
    }

    /** @return list<string> */
    private static function databases(): array
    {
        return [self::prefix().'landlord', ...array_map(self::tenantDatabase(...), self::TENANTS)];
    }

    private static function restoreDirty(): void
    {
        if (isset(self::$dirty[self::prefix().'landlord'])) {
            self::dropTenantDatabasesExcept(array_map(self::tenantDatabase(...), self::TENANTS));
        }

        foreach (array_keys(self::$dirty) as $database) {
            if (isset(self::$snapshots[$database])) {
                self::restore(self::connectionTo($database), self::$snapshots[$database]);
            }
        }

        self::$dirty = [];
    }

    /** @param list<string> $keep */
    private static function dropTenantDatabasesExcept(array $keep): void
    {
        $databases = app(SqlTenantDatabaseCreator::class);

        foreach (array_diff($databases->namesStartingWith(self::tenantDatabase('')), $keep) as $database) {
            $databases->drop($database);
        }
    }

    private static function createDatabaseIfMissing(string $database, string $via): void
    {
        $connection = self::connectionTo($via);

        $exists = $connection->selectOne('select 1 from pg_database where datname = ?', [$database]);

        if ($exists === null) {
            $connection->statement('create database "'.$database.'"');
        }
    }

    private static function connectionTo(string $database): Connection
    {
        config(['database.connections.'.self::RESTORE_CONNECTION.'.database' => $database]);
        DB::purge(self::RESTORE_CONNECTION);

        return DB::connection(self::RESTORE_CONNECTION);
    }

    /** @return array{order: list<string>, rows: array<string, list<array<string, mixed>>>} */
    private static function snapshot(Connection $connection): array
    {
        $order = self::tablesInInsertOrder($connection);
        $rows = [];

        foreach ($order as $table) {
            $rows[$table] = array_map(
                fn (stdClass $row): array => (array) $row,
                $connection->select('select * from "'.$table.'"'),
            );
        }

        return ['order' => $order, 'rows' => $rows];
    }

    /** @param array{order: list<string>, rows: array<string, list<array<string, mixed>>>} $snapshot */
    private static function restore(Connection $connection, array $snapshot): void
    {
        if ($snapshot['order'] === []) {
            return;
        }

        foreach (array_diff(self::tablesInInsertOrder($connection), $snapshot['order']) as $created) {
            $connection->statement('drop table "'.$created.'" cascade');
        }

        $quoted = implode(', ', array_map(fn (string $table): string => '"'.$table.'"', $snapshot['order']));
        $connection->statement("truncate table {$quoted} restart identity cascade");

        foreach ($snapshot['order'] as $table) {
            foreach (array_chunk($snapshot['rows'][$table], 500) as $chunk) {
                $connection->table($table)->insert($chunk);
            }
        }

        foreach ($connection->select(<<<'SQL'
            select table_name, column_name, pg_get_serial_sequence(quote_ident(table_name), column_name) as sequence
            from information_schema.columns
            where table_schema = 'public' and column_default like 'nextval(%'
            SQL) as $serial) {
            $connection->statement(
                "select setval(?, coalesce((select max(\"{$serial->column_name}\") from \"{$serial->table_name}\"), 0) + 1, false)",
                [$serial->sequence],
            );
        }
    }

    /**
     * Every table, ordered so that a table comes after the tables its foreign keys
     * point at.
     *
     * @return list<string>
     */
    private static function tablesInInsertOrder(Connection $connection): array
    {
        $tables = array_map(
            fn (stdClass $row): string => $row->table_name,
            $connection->select(<<<'SQL'
                select table_name from information_schema.tables
                where table_schema = 'public' and table_type = 'BASE TABLE'
                order by table_name
                SQL),
        );

        $dependsOn = array_fill_keys($tables, []);

        foreach ($connection->select(<<<'SQL'
            select distinct tc.table_name as child, ccu.table_name as parent
            from information_schema.table_constraints tc
            join information_schema.constraint_column_usage ccu on ccu.constraint_name = tc.constraint_name
            where tc.constraint_type = 'FOREIGN KEY' and tc.table_schema = 'public'
            SQL) as $edge) {
            if ($edge->child !== $edge->parent && isset($dependsOn[$edge->child])) {
                $dependsOn[$edge->child][] = $edge->parent;
            }
        }

        $ordered = [];
        $visiting = [];
        $visit = function (string $table) use (&$visit, &$ordered, &$visiting, $dependsOn): void {
            if (in_array($table, $ordered, true) || isset($visiting[$table])) {
                return;
            }
            $visiting[$table] = true;
            foreach ($dependsOn[$table] as $parent) {
                $visit($parent);
            }
            $ordered[] = $table;
        };

        foreach ($tables as $table) {
            $visit($table);
        }

        return $ordered;
    }
}
