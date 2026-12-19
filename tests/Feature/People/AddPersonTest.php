<?php

declare(strict_types=1);

use App\Actions\People\AddPerson;
use App\Actions\People\PersonDetails;
use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Mail\InvitationMail;
use App\Models\Member;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** @param array<string, mixed> $overrides */
function addToAcme(array $overrides = [], string $actor = 'admin.ada@acme.test'): TestResponse
{
    return test()->actingAs(account($actor))->post(tenantUrl('acme', '/people'), [
        'email' => 'New.Nina@Example.test',
        'name' => 'New Nina',
        'role' => 'creator',
        'brands' => [acmeBrandId('Acme Cola')],
        'capacity_hours' => '7.5',
        'start_on' => '2027-01-04',
        'is_freelancer' => false,
        ...$overrides,
    ]);
}

function failQueriesStartingWith(string $sql): void
{
    DB::listen(function (QueryExecuted $query) use ($sql) {
        if (str_starts_with($query->sql, $sql)) {
            throw new RuntimeException('Forced failure.');
        }
    });
}

beforeEach(fn () => Mail::fake());

it('I1: adds a new address as an account with no password, an active membership and an invited member', function () {
    addToAcme()->assertSessionHasNoErrors()->assertRedirect(tenantUrl('acme', '/people'));

    $nina = account('new.nina@example.test');
    $membership = $nina->memberships()->sole();

    expect($nina->name)->toBe('New Nina')
        ->and($nina->password)->toBeNull()
        ->and($membership->tenant_id)->toBe(tenant('acme')->id)
        ->and($membership->status)->toBe(MembershipStatus::Active)
        ->and($membership->invited_by)->toBe(account('admin.ada@acme.test')->id);

    inTenant('acme', function () {
        $member = memberFor('new.nina@example.test');

        expect($member->status)->toBe(MemberStatus::Invited)
            ->and($member->roleName())->toBe(Role::Creator)
            ->and($member->brands()->pluck('name')->all())->toBe(['Acme Cola'])
            ->and($member->capacity_hours)->toBe('7.50')
            ->and($member->start_on?->toDateString())->toBe('2027-01-04')
            ->and($member->joined_at)->toBeNull();
    });
});

it('I1: emails a link to the login page with the address filled in, and nothing that acts when opened', function () {
    addToAcme();

    Mail::assertQueued(InvitationMail::class, function (InvitationMail $mail): bool {
        $html = $mail->render();
        preg_match_all('/href="([^"]+)"/', $html, $links);

        expect($mail->hasTo('new.nina@example.test'))->toBeTrue()
            ->and($mail->accountIsNew)->toBeTrue()
            ->and(array_values(array_unique(array_map(html_entity_decode(...), $links[1]))))->toBe([config('app.url'), route('login', ['email' => 'new.nina@example.test'])])
            ->and($html)->toContain('Admin Ada has added you to Acme')
            ->and($html)->not->toMatch('/\b\d{6}\b/');

        return true;
    });
});

it('I1: makes the member active when they first log in by code and come in', function () {
    addToAcme();

    $browser = codeLoggedInBrowserFor('new.nina@example.test');
    $browser->get(tenantUrl('acme'))->assertOk();

    inTenant('acme', function () {
        expect(memberFor('new.nina@example.test')->status)->toBe(MemberStatus::Active)
            ->and(memberFor('new.nina@example.test')->joined_at)->not->toBeNull();
    });
});

it('fills in the login page from the invitation link', function () {
    $this->get(route('login', ['email' => ' New.Nina@Example.test ']))->assertInertia(fn ($page) => $page->where('email', 'new.nina@example.test'));
});

it('I2: invites an existing account with a pending membership that grants nothing yet', function () {
    addToAcme(['email' => 'admin.zed@zenith.test', 'name' => 'Someone Else', 'role' => 'planner'])->assertSessionHasNoErrors();

    $zed = account('admin.zed@zenith.test');

    expect($zed->name)->toBe('Admin Zed')
        ->and($zed->memberships()->where('tenant_id', tenant('acme')->id)->sole()->status)->toBe(MembershipStatus::Pending)
        ->and(inTenant('acme', fn () => [memberFor('admin.zed@zenith.test')->name, memberFor('admin.zed@zenith.test')->status]))->toBe(['Admin Zed', MemberStatus::Invited]);

    $this->actingAs($zed)->get(tenantUrl('acme'))->assertNotFound();

    Mail::assertQueued(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('admin.zed@zenith.test')
        && ! $mail->accountIsNew
        && str_contains($mail->render(), 'accept the invitation'));
});

it('I4: reuses the member row of someone removed earlier, with the new details', function () {
    $max = account('multi.max@briefish.test');
    $this->actingAs(account('admin.ada@acme.test'))->delete(tenantUrl('acme', "/people/{$max->id}"))->assertSessionHasNoErrors();

    addToAcme(['email' => 'multi.max@briefish.test', 'role' => 'briefer', 'brands' => [acmeBrandId('Acme Snacks')]])->assertSessionHasNoErrors();

    inTenant('acme', function () use ($max) {
        $member = memberFor('multi.max@briefish.test');

        expect($member->id)->toBe($max->id)
            ->and($member->status)->toBe(MemberStatus::Invited)
            ->and($member->removed_at)->toBeNull()
            ->and($member->roleName())->toBe(Role::Briefer)
            ->and($member->brands()->pluck('name')->all())->toBe(['Acme Snacks']);
    });
});

it('I4: reuses the member row of someone who declined', function () {
    $pia = account('planner.pia@acme.test');
    $this->actingAs($pia)->post(route('invitations.decline', $pia->memberships()->where('status', 'pending')->sole()))->assertRedirect();

    $this->actingAs(account('admin.zed@zenith.test'))->post(tenantUrl('zenith', '/people'), [
        'email' => 'planner.pia@acme.test', 'name' => 'Planner Pia', 'role' => 'creator', 'brands' => [],
    ])->assertSessionHasNoErrors();

    expect(inTenant('zenith', fn () => [memberFor('planner.pia@acme.test')->status, memberFor('planner.pia@acme.test')->roleName()]))
        ->toBe([MemberStatus::Invited, Role::Creator]);
});

it('I5: refuses someone already active, invited or pending in the tenant', function (string $email) {
    $before = Membership::query()->count();

    addToAcme(['email' => $email])->assertSessionHasErrors(['action' => AddPerson::ALREADY_MEMBER]);

    expect(Membership::query()->count())->toBe($before);
    Mail::assertNothingQueued();
})->with(['creator.cai@acme.test', 'invited.ivy@acme.test', 'Multi.Max@briefish.test']);

it('I5: refuses someone with a pending invitation to the tenant', function () {
    $this->actingAs(account('admin.zed@zenith.test'))->post(tenantUrl('zenith', '/people'), [
        'email' => 'planner.pia@acme.test', 'name' => 'Planner Pia', 'role' => 'creator', 'brands' => [],
    ])->assertSessionHasErrors(['action' => AddPerson::ALREADY_MEMBER]);
});

it('I5: refuses someone still a member in the tenant even if their membership has gone, undoing the new one', function () {
    $cai = account('creator.cai@acme.test');
    $cai->memberships()->delete();

    addToAcme(['email' => 'creator.cai@acme.test'])->assertSessionHasErrors(['action' => AddPerson::ALREADY_MEMBER]);

    expect($cai->memberships()->exists())->toBeFalse()
        ->and(inTenant('acme', fn () => memberFor('creator.cai@acme.test')->status))->toBe(MemberStatus::Active);
    Mail::assertNothingQueued();
});

it('I5: refuses a Superuser\'s address', function () {
    addToAcme(['email' => 'super.sam@briefish.test'])->assertSessionHasErrors(['action' => AddPerson::SUPERUSER]);

    expect(account('super.sam@briefish.test')->memberships()->count())->toBe(0);
});

it('I5: gives a closed account\'s former address a new account and member row', function () {
    $cleoId = User::query()->where('name', 'Closed Cleo')->sole()->id;

    addToAcme(['email' => 'closed.cleo@acme.test', 'name' => 'Cleo Again'])->assertSessionHasNoErrors();

    $again = account('closed.cleo@acme.test');

    expect($again->id)->not->toBe($cleoId)
        ->and(inTenant('acme', fn () => [memberFor('closed.cleo@acme.test')->status, Member::query()->findOrFail($cleoId)->status]))
        ->toBe([MemberStatus::Invited, MemberStatus::Removed]);
});

it('I6: leaves no account, membership or email when the tenant rows fail', function () {
    failQueriesStartingWith('insert into "members"');

    addToAcme()->assertServerError();

    expect(User::query()->where('email', 'new.nina@example.test')->exists())->toBeFalse()
        ->and(Membership::query()->where('tenant_id', tenant('acme')->id)->whereDoesntHave('user')->exists())->toBeFalse();
    Mail::assertNothingQueued();
});

it('I6: keeps an existing account but removes the new membership when the tenant rows fail', function () {
    failQueriesStartingWith('insert into "members"');

    addToAcme(['email' => 'admin.zed@zenith.test'])->assertServerError();

    expect(account('admin.zed@zenith.test')->memberships()->pluck('tenant_id')->all())->toBe([tenant('zenith')->id]);
    Mail::assertNothingQueued();
});

it('I6: writes nothing in the tenant when the landlord rows fail', function () {
    failQueriesStartingWith('insert into "memberships"');

    addToAcme()->assertServerError();

    expect(User::query()->where('email', 'new.nina@example.test')->exists())->toBeFalse()
        ->and(inTenant('acme', fn (): bool => Member::query()->where('email', 'new.nina@example.test')->exists()))->toBeFalse();
});

it('I6: undoes everything when a grant names a brand that doesn\'t exist', function () {
    addToAcme(['brands' => [(string) Str::uuid7()]])->assertSessionHasErrors('action');

    expect(User::query()->where('email', 'new.nina@example.test')->exists())->toBeFalse();
    Mail::assertNothingQueued();
});

it('P4: refuses the freelancer flag on anyone but a Creator', function () {
    addToAcme(['role' => 'planner', 'is_freelancer' => true])->assertSessionHasErrors(['is_freelancer' => PersonDetails::FREELANCER_ONLY_CREATOR]);
    addToAcme(['role' => 'creator', 'is_freelancer' => true])->assertSessionHasNoErrors();

    expect(inTenant('acme', fn (): bool => memberFor('new.nina@example.test')->is_freelancer))->toBeTrue();
});

it('P5: takes capacity as 0 to 24 hours with up to two decimals, or empty', function (mixed $capacity, bool $valid) {
    $response = addToAcme(['capacity_hours' => $capacity]);

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('capacity_hours');
})->with([
    [0, true], [24, true], ['7.25', true], [null, true],
    [-1, false], ['24.01', false], ['7.255', false], ['lots', false],
]);

it('P6: starts the person today unless a start day is given', function () {
    $this->travelTo('2027-03-10 12:00');

    addToAcme(['start_on' => null])->assertSessionHasNoErrors();

    expect(inTenant('acme', fn (): ?string => memberFor('new.nina@example.test')->start_on?->toDateString()))->toBe('2027-03-10');
});

it('needs people.manage to add a person', function () {
    addToAcme([], 'planner.pia@acme.test')->assertForbidden();

    expect(User::query()->where('email', 'new.nina@example.test')->exists())->toBeFalse();
});
