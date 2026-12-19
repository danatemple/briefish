<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\Membership;
use Illuminate\Support\Facades\DB;

/**
 * Spec I3. Accepting doesn't enter the tenant: the member stays invited until they first
 * come in. Declining is allowed even for an invited last Tenant Admin, since it is the
 * person's own choice.
 */
final class RespondToInvitation
{
    public function __construct(private readonly MarkMemberRemoved $markRemoved) {}

    public function accept(Membership $membership): void
    {
        $membership->status = MembershipStatus::Active;
        $membership->accepted_at = now();
        $membership->save();
    }

    public function decline(Membership $membership): void
    {
        $membership->tenant->execute(fn () => DB::connection('tenant')->transaction(function () use ($membership): void {
            $member = Member::query()->find($membership->user_id);

            if ($member !== null) {
                $this->markRemoved->handle($member);
            }
        }));

        $membership->delete();
    }
}
