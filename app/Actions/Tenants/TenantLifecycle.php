<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Exceptions\ActionRefused;
use App\Models\Tenant;
use Illuminate\Support\Facades\Validator;

/**
 * Status and deletion are separate, so a restored tenant comes back with the status it
 * had when it was deleted.
 */
final class TenantLifecycle
{
    public function rename(Tenant $tenant, string $name): void
    {
        Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:100']])->validate();

        $tenant->update(['name' => $name]);
    }

    public function deactivate(Tenant $tenant): void
    {
        $this->changeStatus($tenant, from: TenantStatus::Active, to: TenantStatus::Deactivated);
    }

    public function reactivate(Tenant $tenant): void
    {
        $this->changeStatus($tenant, from: TenantStatus::Deactivated, to: TenantStatus::Active);
    }

    public function delete(Tenant $tenant): void
    {
        $tenant->delete();
    }

    public function restore(Tenant $tenant): void
    {
        if (! $tenant->trashed()) {
            throw new ActionRefused("{$tenant->subdomain} isn't deleted.");
        }

        $tenant->restore();
    }

    private function changeStatus(Tenant $tenant, TenantStatus $from, TenantStatus $to): void
    {
        if ($tenant->status !== $from) {
            throw new ActionRefused("{$tenant->subdomain} is {$tenant->status->value}; only an {$from->value} tenant can be made {$to->value}.");
        }

        $tenant->update(['status' => $to]);
    }
}
