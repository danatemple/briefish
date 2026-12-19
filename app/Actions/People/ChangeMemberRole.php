<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Auth\MemberPermissions;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Spec R6–R8 and P4. Needs the member's tenant to be current. */
final class ChangeMemberRole
{
    public const string OWN_ROLE = 'You can\'t change your own role.';

    public function __construct(
        private readonly TenantAdmins $tenantAdmins,
        private readonly MemberPermissions $permissions,
    ) {}

    public function handle(User $actor, Member $member, Role $role): void
    {
        if ($actor->id === $member->id) {
            throw new ActionRefused(self::OWN_ROLE);
        }

        DB::connection('tenant')->transaction(function () use ($member, $role): void {
            if ($member->hasRole(Role::TenantAdmin->value) && $role !== Role::TenantAdmin) {
                $this->tenantAdmins->refuseLosingLast($member);
            }

            $member->syncRoles($role->value);

            if ($role !== Role::Creator) {
                $member->is_freelancer = false;
            }

            $member->save();
        });

        $this->permissions->forget();
    }
}
