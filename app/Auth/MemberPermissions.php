<?php

declare(strict_types=1);

namespace App\Auth;

use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;

/**
 * What an account may do in the current tenant. Both the Gate and the permissions shared
 * with the frontend read this, so they can't disagree. Outside a tenant nobody has any
 * permission. Registered as scoped: the memo lasts one request or job.
 */
final class MemberPermissions
{
    /** @var array<string, list<Permission>> */
    private array $memo = [];

    /** @return list<Permission> */
    public function of(User $user): array
    {
        $tenant = Tenant::current();

        if ($tenant === null) {
            return [];
        }

        return $this->memo["{$tenant->id}|{$user->id}"] ??= $this->load($user);
    }

    public function has(User $user, Permission $permission): bool
    {
        return in_array($permission, $this->of($user), true);
    }

    public function forget(): void
    {
        $this->memo = [];
    }

    /** @return list<Permission> */
    private function load(User $user): array
    {
        if ($user->is_superuser) {
            // A Superuser has no schedule, so there is nothing to register time against.
            return array_values(array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => $permission !== Permission::TimeRegister,
            ));
        }

        $member = Member::query()
            ->whereKey($user->id)
            ->where('kind', MemberKind::Person)
            ->where('status', '!=', MemberStatus::Removed)
            ->first();

        if ($member === null) {
            return [];
        }

        $names = $member->getAllPermissions()->pluck('name')->all();

        return array_values(array_filter(
            Permission::cases(),
            fn (Permission $permission): bool => in_array($permission->value, $names, true),
        ));
    }
}
