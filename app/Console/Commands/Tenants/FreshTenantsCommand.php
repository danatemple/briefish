<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Tenancy\SqlTenantDatabaseCreator;
use App\Tenancy\TenantDatabaseName;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\Prohibitable;

/**
 * migrate:fresh only empties the landlord, which leaves the old tenant databases behind,
 * and creating a tenant refuses a name whose database already exists.
 */
#[Signature('tenants:fresh {--seed : Seed the base world afterwards}')]
#[Description('Drop every tenant database with this environment prefix, then run migrate:fresh on the landlord')]
class FreshTenantsCommand extends Command
{
    use Prohibitable;

    public function handle(SqlTenantDatabaseCreator $databases): int
    {
        if ($this->isProhibited()) {
            return self::FAILURE;
        }

        foreach ($databases->namesStartingWith(TenantDatabaseName::for('')) as $database) {
            $databases->drop($database);
            $this->components->task("Dropped {$database}");
        }

        return $this->call('migrate:fresh', ['--force' => true, '--seed' => (bool) $this->option('seed')]);
    }
}
