<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\SyncRolesAndPermissions;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

final class TenantMigrations
{
    public function __construct(
        private readonly Migrator $migrator,
        private readonly SyncRolesAndPermissions $rolesAndPermissions,
    ) {}

    /** @return list<string> */
    public function paths(): array
    {
        /** @var list<string> $paths */
        $paths = config()->array('tenancy.migration_paths');

        return array_map(base_path(...), $paths);
    }

    /**
     * Roles and permissions are synced from code after every run, which is how a change to
     * the mapping reaches every tenant: provisioning and each deploy both run this.
     */
    public function run(Tenant $tenant): void
    {
        $tenant->execute(function (): void {
            $exitCode = Artisan::call('migrate', [
                '--database' => 'tenant',
                '--path' => $this->paths(),
                '--realpath' => true,
                '--force' => true,
            ]);

            if ($exitCode !== 0) {
                throw new RuntimeException(trim(Artisan::output()));
            }

            $this->rolesAndPermissions->sync();
        });
    }

    /** @return list<string> */
    public function pending(Tenant $tenant): array
    {
        return $tenant->execute(fn (): array => $this->migrator->usingConnection('tenant', function (): array {
            $files = array_keys($this->migrator->getMigrationFiles($this->paths()));

            if (! $this->migrator->repositoryExists()) {
                return $files;
            }

            return array_values(array_diff($files, $this->migrator->getRepository()->getRan()));
        }));
    }
}
