<?php

declare(strict_types=1);

namespace App\Auth;

use App\Enums\TenantStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Has access": the account is open, and is a Superuser or has a pending or active
 * membership in a tenant that members can enter.
 */
final class AccountAccess
{
    public function hasAccess(User $user): bool
    {
        if ($user->isClosed()) {
            return false;
        }

        return $user->is_superuser || $user->memberships()
            ->whereHas('tenant', fn (Builder $tenant) => $tenant
                ->where('status', TenantStatus::Active)
                ->where('is_template', false))
            ->exists();
    }
}
