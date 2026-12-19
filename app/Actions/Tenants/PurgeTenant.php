<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Actions\Accounts\CloseAccount;
use App\Exceptions\ActionRefused;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantDatabaseCreator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

        $this->databases->drop($tenant->database);
        Storage::deleteDirectory("tenants/{$tenant->id}");

        DB::connection('landlord')->transaction(function () use ($tenant): void {
            $tenant->memberships()->delete();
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
