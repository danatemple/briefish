<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Actions\Accounts\RenameAccount;
use App\Enums\MemberStatus;
use App\Exceptions\ActionRefused;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Spec P3: role, grants, capacity, start day and the freelancer flag change together or
 * not at all. The name belongs to the account (Q2): the person themselves and a Superuser
 * may change it, and a Tenant Admin only while the person is still invited, to fix a typo.
 */
final class UpdatePerson
{
    public const string NAME_NOT_YOURS = 'Only they can change their name once they have joined.';

    public function __construct(
        private readonly ChangeMemberRole $changeRole,
        private readonly SetBrandGrants $setBrandGrants,
        private readonly RenameAccount $renameAccount,
    ) {}

    public function handle(User $actor, Member $member, PersonDetails $details, ?string $name = null): void
    {
        $renamed = $name !== null && $name !== $member->name;

        if ($renamed && ! ($actor->id === $member->id || $actor->is_superuser || $member->status === MemberStatus::Invited)) {
            throw new ActionRefused(self::NAME_NOT_YOURS);
        }

        $account = User::query()->findOrFail($member->id);

        DB::connection('tenant')->transaction(function () use ($actor, $member, $details, $name, $renamed, $account): void {
            if ($member->roleName() !== $details->role) {
                $this->changeRole->handle($actor, $member, $details->role);
            }

            $member->fill([
                'is_freelancer' => $details->isFreelancer && $details->role->allowsFreelancer(),
                'capacity_hours' => $details->capacityHours,
                'start_on' => $details->startOn ?? $member->start_on,
            ]);

            if ($renamed) {
                $member->name = $name;
            }

            $member->save();
            $this->setBrandGrants->handle($actor, $member, $details->brandIds);

            // Last, so a landlord failure still rolls back the tenant changes.
            if ($renamed) {
                $account->name = $name;
                $account->save();
            }
        });

        if ($renamed) {
            $this->renameAccount->copyToTenants($account);
        }
    }
}
