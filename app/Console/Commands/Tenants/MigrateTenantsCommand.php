<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Tenancy\TenantMigrations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

#[Signature('tenants:migrate')]
#[Description('Run the tenant migrations on every provisioned tenant, one at a time, stopping at the first failure')]
class MigrateTenantsCommand extends Command
{
    public function handle(TenantMigrations $migrations): int
    {
        foreach (self::provisionedTenants()->get() as $tenant) {
            try {
                $migrations->run($tenant);
            } catch (Throwable $exception) {
                $this->components->error("Migrating {$tenant->subdomain} failed, so later tenants were not migrated: {$exception->getMessage()}");

                return self::FAILURE;
            }

            $this->components->task($tenant->subdomain);
        }

        return self::SUCCESS;
    }

    /**
     * Deleted tenants are included, so one that is restored has an up-to-date schema.
     * Tenants still provisioning are migrated by provisioning.
     *
     * @return Builder<Tenant>
     */
    public static function provisionedTenants(): Builder
    {
        return Tenant::withTrashed()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::Deactivated])
            ->orderByDesc('is_template')
            ->orderBy('subdomain');
    }
}
