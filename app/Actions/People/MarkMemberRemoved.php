<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Enums\MemberStatus;
use App\Models\Member;
use Illuminate\Support\Facades\DB;

/**
 * The tenant side of removing someone (P7) or of declining an invitation (I3). The row
 * stays, keeping the name on history and the email for the self-signup check (SU4).
 * Must run inside a transaction on the tenant connection.
 */
final class MarkMemberRemoved
{
    public function handle(Member $member): void
    {
        $member->syncRoles([]);
        DB::connection('tenant')->table('brand_member')->where('member_id', $member->id)->delete();

        $member->status = MemberStatus::Removed;
        $member->removed_at = now();
        $member->is_freelancer = false;
        $member->save();
    }
}
