<?php

declare(strict_types=1);

namespace App\Auth;

use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantAccess;

/**
 * Spec IM1: who may impersonate whom, always inside one tenant. Checked when the link is
 * issued and again when it is used, since either side may have changed in between.
 */
final readonly class ImpersonationRules
{
    public const string SELF = 'You can\'t impersonate yourself.';

    public const string SUPERUSER = 'Superusers can\'t be impersonated.';

    public const string TENANT_ADMIN = 'Only a Superuser can impersonate a Tenant Admin.';

    public const string NOT_ALLOWED = 'You can\'t impersonate people in this workspace.';

    public const string CANT_ENTER = 'They can\'t come into this workspace yet, so they can\'t be impersonated.';

    public function __construct(
        private MemberPermissions $permissions,
        private TenantAccess $access,
    ) {}

    /** The reason the actor may not impersonate the target, or null if they may. Needs the tenant to be current. */
    public function refusal(User $actor, User $target, Tenant $tenant): ?string
    {
        if ($actor->id === $target->id) {
            return self::SELF;
        }

        if ($target->is_superuser) {
            return self::SUPERUSER;
        }

        if ($actor->isClosed() || ! $this->permissions->has($actor, Permission::PeopleImpersonate)) {
            return self::NOT_ALLOWED;
        }

        $member = Member::query()
            ->whereKey($target->id)
            ->where('kind', MemberKind::Person)
            ->where('status', '!=', MemberStatus::Removed)
            ->first();

        if ($member === null || $target->isClosed() || ! $this->access->mayEnter($target, $tenant)) {
            return self::CANT_ENTER;
        }

        if (! $actor->is_superuser && $member->hasRole(Role::TenantAdmin->value)) {
            return self::TENANT_ADMIN;
        }

        return null;
    }
}
