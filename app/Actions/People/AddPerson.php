<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Enums\MemberKind;
use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Exceptions\ActionRefused;
use App\Mail\InvitationMail;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Spec P2 and I1–I6. A new address gets an account and an active membership; an existing
 * account gets a pending membership to accept. Either way the member is invited until
 * they first come in. The name only applies to a new account: an existing account keeps
 * its own (Q2).
 */
final class AddPerson
{
    public const string ALREADY_MEMBER = 'That person is already in this workspace.';

    public const string SUPERUSER = 'That address belongs to a Superuser, who can come in without being added.';

    public function __construct(
        private readonly EnrolInTenant $enrol,
        private readonly SetBrandGrants $setBrandGrants,
    ) {}

    public function handle(User $actor, Tenant $tenant, string $email, string $name, PersonDetails $details): Member
    {
        $email = User::normaliseEmail($email);
        $existing = User::query()->where('email', $email)->first();

        if ($existing?->is_superuser) {
            throw new ActionRefused(self::SUPERUSER);
        }

        if ($existing !== null && Membership::query()->where('user_id', $existing->id)->where('tenant_id', $tenant->id)->exists()) {
            throw new ActionRefused(self::ALREADY_MEMBER);
        }

        [, $member] = $this->enrol->handle(
            $tenant,
            $email,
            $name,
            $existing === null ? MembershipStatus::Active : MembershipStatus::Pending,
            $actor,
            fn (User $user): Member => $this->writeMember($actor, $user, $details),
        );

        Mail::to($email)->queue(new InvitationMail($email, $tenant->name, $actor->name, accountIsNew: $existing === null));

        return $member;
    }

    /** Someone removed earlier, or who declined, keeps their member row (I4). */
    private function writeMember(User $actor, User $user, PersonDetails $details): Member
    {
        $member = Member::query()->lockForUpdate()->find($user->id) ?? new Member(['id' => $user->id]);

        if ($member->exists && $member->status !== MemberStatus::Removed) {
            throw new ActionRefused(self::ALREADY_MEMBER);
        }

        $member->fill([
            'name' => $user->name,
            'email' => $user->email,
            'status' => MemberStatus::Invited,
            'kind' => MemberKind::Person,
            'is_freelancer' => $details->isFreelancer && $details->role->allowsFreelancer(),
            'capacity_hours' => $details->capacityHours,
            'start_on' => $details->startOn ?? today()->toDateString(),
            'joined_at' => null,
            'removed_at' => null,
        ])->save();

        $member->syncRoles($details->role->value);
        $this->setBrandGrants->handle($actor, $member, $details->brandIds);

        return $member;
    }
}
