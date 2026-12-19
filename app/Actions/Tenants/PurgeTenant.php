<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Actions\Accounts\CloseAccount;
use App\Exceptions\ActionRefused;
use App\Models\ImpersonationToken;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantCache;
use App\Tenancy\TenantDatabaseCreator;
use App\Tenancy\TenantFiles;
use Illuminate\Support\Facades\DB;

/**
 * Removes a deleted tenant for good. The database goes first, so a failure part-way
 * leaves the tenant row in place and the purge can be run again.
 */
final class PurgeTenant
{
    public function __construct(
        private readonly TenantDatabaseCreator $databases,
        private readonly CloseAccount $closeAccount,
    ) {}

    public function handle(Tenant $tenant): void
    {
        if (! $tenant->trashed()) {
            throw new ActionRefused("{$tenant->subdomain} must be deleted before it can be purged.");
        }

        $memberIds = $tenant->memberships()->pluck('user_id');

        TenantCache::forget($tenant);
        $this->databases->drop($tenant->database);
        TenantFiles::root()->deleteDirectory(TenantFiles::directory($tenant));

        DB::connection('landlord')->transaction(function () use ($tenant): void {
            $tenant->memberships()->delete();
            $tenant->emailDomains()->delete();
            ImpersonationToken::query()->where('tenant_id', $tenant->id)->delete();
            User::query()->where('last_tenant_id', $tenant->id)->update(['last_tenant_id' => null]);
            $tenant->forceDelete();
        });

        User::query()
            ->whereIn('id', $memberIds)
            ->where('is_superuser', false)
            ->whereDoesntHave('memberships')
            ->each(fn (User $user) => $this->closeAccount->handle($user));
    }
}
