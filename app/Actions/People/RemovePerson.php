<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Actions\Accounts\CloseAccount;
use App\Auth\MemberPermissions;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Spec P7. The tenant side goes first: if the landlord side then fails, the member row
 * already refuses entry (EnterTenant checks it on every request).
 */
final class RemovePerson
{
    public const string SELF = 'You can\'t remove yourself.';

    public function __construct(
        private readonly TenantAdmins $tenantAdmins,
        private readonly MarkMemberRemoved $markRemoved,
        private readonly CloseAccount $closeAccount,
        private readonly MemberPermissions $permissions,
    ) {}

    public function handle(User $actor, Tenant $tenant, Member $member): void
    {
        if ($actor->id === $member->id) {
            throw new ActionRefused(self::SELF);
        }

        DB::connection('tenant')->transaction(function () use ($member): void {
            if ($member->hasRole(Role::TenantAdmin->value)) {
                $this->tenantAdmins->refuseLosingLast($member);
            }

            $this->markRemoved->handle($member);
        });

        $this->permissions->forget();

        Membership::query()->where('user_id', $member->id)->where('tenant_id', $tenant->id)->delete();
        User::query()->whereKey($member->id)->where('last_tenant_id', $tenant->id)->update(['last_tenant_id' => null]);

        $user = User::query()->find($member->id);

        if ($user !== null && ! $user->is_superuser && ! $user->memberships()->exists()) {
            $this->closeAccount->handle($user, $actor);
        }
    }
}
