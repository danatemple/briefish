<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

final class TenantMigrations
{
    public function __construct(private readonly Migrator $migrator) {}

    /** @return list<string> */
    public function paths(): array
    {
        /** @var list<string> $paths */
        $paths = config()->array('tenancy.migration_paths');

        return array_map(base_path(...), $paths);
    }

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
