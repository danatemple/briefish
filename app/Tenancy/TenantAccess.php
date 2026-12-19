<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Enums\TenantStatus;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may enter which tenant. Checked on every request to a tenant domain, from the
 * database, so a removal or deactivation applies from the next request.
 */
final class TenantAccess
{
    /**
     * Tenants the user may enter, as far as the landlord database can tell. Members also
     * need a member row that isn't removed: see memberIsPresent().
     *
     * @return Builder<Tenant>
     */
    public function enterable(User $user): Builder
    {
        $tenants = Tenant::query();

        if ($user->isClosed()) {
            return $tenants->whereRaw('false');
        }

        if ($user->is_superuser) {
            return $tenants->whereIn('status', [TenantStatus::Active, TenantStatus::Deactivated]);
        }

        return $tenants
            ->where('status', TenantStatus::Active)
            ->where('is_template', false)
            ->whereHas('memberships', fn (Builder $membership) => $membership
                ->where('user_id', $user->id)
                ->where('status', MembershipStatus::Active));
    }

    public function mayEnter(User $user, Tenant $tenant): bool
    {
        if (! $this->enterable($user)->whereKey($tenant->id)->exists()) {
            return false;
        }

        return $user->is_superuser || $tenant->execute(fn (): bool => $this->memberIsPresent($user));
    }

    /** Needs the tenant to be current. */
    public function memberIsPresent(User $user): bool
    {
        return Member::query()->whereKey($user->id)->where('status', '!=', MemberStatus::Removed)->exists();
    }
}
