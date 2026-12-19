<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\People\RespondToInvitation;
use App\Enums\MembershipStatus;
use App\Enums\TenantStatus;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

/** Spec I3, on the apex domain. Only your own pending invitations, to an active tenant. */
class InvitationController extends Controller
{
    public function accept(#[CurrentUser] User $user, Membership $membership, RespondToInvitation $respond): RedirectResponse
    {
        $respond->accept($this->pendingFor($user, $membership));

        return to_route('tenants.index');
    }

    public function decline(#[CurrentUser] User $user, Membership $membership, RespondToInvitation $respond): RedirectResponse
    {
        $respond->decline($this->pendingFor($user, $membership));

        return to_route('tenants.index');
    }

    private function pendingFor(User $user, Membership $membership): Membership
    {
        $tenant = $membership->tenant()->first();

        abort_unless(
            $membership->user_id === $user->id
                && $membership->status === MembershipStatus::Pending
                && $tenant !== null
                && $tenant->status === TenantStatus::Active
                && ! $tenant->is_template,
            404,
        );

        return $membership;
    }
}
