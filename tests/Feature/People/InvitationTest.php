<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Models\Membership;

function piaZenithInvitation(): Membership
{
    return account('planner.pia@acme.test')->memberships()->where('tenant_id', tenant('zenith')->id)->sole();
}

it('I3: accepting makes the membership active without entering, and the member joins on first entry', function () {
    $browser = loggedInBrowser('planner.pia@acme.test');

    $browser->post(route('invitations.accept', piaZenithInvitation()))->assertRedirect(route('tenants.index'));

    expect(piaZenithInvitation()->status)->toBe(MembershipStatus::Active)
        ->and(piaZenithInvitation()->accepted_at)->not->toBeNull()
        ->and(inTenant('zenith', fn () => memberFor('planner.pia@acme.test')->status))->toBe(MemberStatus::Invited);

    $browser->get(tenantUrl('zenith'))->assertOk();
    expect(inTenant('zenith', fn () => memberFor('planner.pia@acme.test')->status))->toBe(MemberStatus::Active);
});

it('I3: declining deletes the membership and marks the member removed', function () {
    $invitation = piaZenithInvitation();

    loggedInBrowser('planner.pia@acme.test')->post(route('invitations.decline', $invitation))->assertRedirect(route('tenants.index'));

    expect(Membership::query()->find($invitation->id))->toBeNull()
        ->and(inTenant('zenith', fn () => [memberFor('planner.pia@acme.test')->status, memberFor('planner.pia@acme.test')->getRoleNames()->all()]))
        ->toBe([MemberStatus::Removed, []]);
});

it('I3: answers only your own pending invitations', function (string $email, Closure $membership) {
    $target = $membership();

    foreach (['accept', 'decline'] as $answer) {
        $this->actingAs(account($email))->post(route("invitations.{$answer}", $target))->assertNotFound();
    }

    expect($target->fresh())->not->toBeNull();
})->with([
    'someone else\'s' => ['admin.ada@acme.test', fn () => piaZenithInvitation()],
    'already active' => ['planner.pia@acme.test', fn () => account('planner.pia@acme.test')->memberships()->where('tenant_id', tenant('acme')->id)->sole()],
]);

it('I3: refuses an invitation to a tenant that is not active', function () {
    $this->artisan('tenant:deactivate', ['subdomain' => 'zenith'])->assertSuccessful();

    $this->actingAs(account('planner.pia@acme.test'))->post(route('invitations.accept', piaZenithInvitation()))->assertNotFound();
});
