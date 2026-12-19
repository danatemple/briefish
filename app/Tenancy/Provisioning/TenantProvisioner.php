<?php

declare(strict_types=1);

namespace App\Tenancy\Provisioning;

use App\Enums\TenantStatus;
use App\Exceptions\ActionRefused;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

final class TenantProvisioner
{
    /** @var list<class-string<ProvisioningStep>> */
    public const array STEPS = [
        CreateTenantDatabase::class,
        MigrateTenantDatabase::class,
        CopyTemplateDefaults::class,
    ];

    /**
     * Leaves the tenant active, or failed with the error recorded. Failures are reported,
     * not thrown, so the caller can read the outcome from the tenant.
     */
    public function provision(Tenant $tenant): void
    {
        if (! in_array($tenant->status, [TenantStatus::Provisioning, TenantStatus::Failed], true)) {
            throw new ActionRefused("{$tenant->subdomain} is already provisioned.");
        }

        $lock = Cache::lock("tenant-provisioning:{$tenant->id}", 600);

        if (! $lock->get()) {
            throw new ActionRefused("{$tenant->subdomain} is already being provisioned.");
        }

        try {
            $tenant->forceFill(['status' => TenantStatus::Provisioning, 'provisioning_error' => null])->save();

            foreach (self::STEPS as $step) {
                app($step)->run($tenant);
            }

            $tenant->forceFill(['status' => TenantStatus::Active, 'provisioned_at' => now()])->save();
        } catch (Throwable $exception) {
            $tenant->forceFill([
                'status' => TenantStatus::Failed,
                'provisioning_error' => Str::limit($exception->getMessage(), 2000),
            ])->save();

            report($exception);
        } finally {
            $lock->release();
        }
    }
}
