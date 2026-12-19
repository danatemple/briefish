<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Bookkeeping for the first request to a tenant in each session. Never used to decide
 * access: the session only remembers that the entry was recorded.
 */
final class RecordTenantEntry
{
    private const string SESSION_KEY = 'tenancy.entered';

    /** Needs the tenant to be current. */
    public function handle(Request $request, User $user, Tenant $tenant): void
    {
        $entered = $request->session()->get(self::SESSION_KEY, []);

        if (! is_array($entered) || in_array($tenant->id, $entered, true)) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, [...$entered, $tenant->id]);
        $user->forceFill(['last_tenant_id' => $tenant->id])->save();

        if ($user->is_superuser) {
            $this->refreshSuperuserMember($user);

            return;
        }

        $user->memberships()->where('tenant_id', $tenant->id)->update(['last_entered_at' => now()]);
        Member::query()
            ->whereKey($user->id)
            ->where('status', MemberStatus::Invited)
            ->update(['status' => MemberStatus::Active, 'joined_at' => now()]);
    }

    /**
     * Tenant rows that name a person always name a member, so a Superuser who acts in a
     * tenant gets a hidden member row of kind superuser (spec Q1).
     */
    private function refreshSuperuserMember(User $user): void
    {
        $member = Member::query()->find($user->id) ?? new Member([
            'id' => $user->id,
            'kind' => MemberKind::Superuser,
            'status' => MemberStatus::Active,
            'joined_at' => now(),
        ]);

        $member->fill(['name' => $user->name, 'email' => $user->email])->save();
    }
}
