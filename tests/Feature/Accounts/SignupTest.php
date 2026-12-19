<?php

declare(strict_types=1);

use App\Auth\LoginCodes;
use App\Enums\AuthCodePurpose;
use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Http\Controllers\Auth\CodeLoginController;
use App\Http\Controllers\EmailDomainController;
use App\Mail\LoginCodeMail;
use App\Models\Member;
use App\Models\TenantEmailDomain;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(fn () => Mail::fake());

it('SU1: lets a Tenant Admin list a domain for their tenant', function () {
    $this->actingAs(account('admin.zed@zenith.test'))
        ->post(tenantUrl('zenith', '/settings/email-domains'), ['domain' => ' Zenith.TEST '])
        ->assertSessionHasNoErrors();

    $domain = TenantEmailDomain::query()->where('domain', 'zenith.test')->sole();

    expect($domain->tenant_id)->toBe(tenant('zenith')->id)
        ->and($domain->created_by)->toBe(account('admin.zed@zenith.test')->id);

    $this->actingAs(account('admin.zed@zenith.test'))->get(tenantUrl('zenith', '/settings/email-domains'))
        ->assertInertia(fn ($page) => $page->component('settings/email-domains')->where('domains', [['id' => $domain->id, 'domain' => 'zenith.test']]));
});

it('SU1: refuses a domain another tenant has, without naming it', function () {
    $this->actingAs(account('admin.zed@zenith.test'))
        ->post(tenantUrl('zenith', '/settings/email-domains'), ['domain' => 'ACME.test'])
        ->assertSessionHasErrors(['domain' => EmailDomainController::TAKEN]);

    expect(EmailDomainController::TAKEN)->not->toContain('Acme')
        ->and(TenantEmailDomain::query()->where('domain', 'acme.test')->sole()->tenant_id)->toBe(tenant('acme')->id);
});

it('SU1: refuses something that isn\'t a domain', function (string $domain) {
    $this->actingAs(account('admin.zed@zenith.test'))
        ->post(tenantUrl('zenith', '/settings/email-domains'), ['domain' => $domain])
        ->assertSessionHasErrors(['domain' => EmailDomainController::INVALID]);
})->with(['@zenith.test', 'zenith', 'zen ith.test', '-zenith.test', 'someone@zenith.test']);

it('SU1: removes a domain of its own tenant only', function () {
    $acmeDomain = TenantEmailDomain::query()->where('domain', 'acme.test')->sole();

    $this->actingAs(account('admin.zed@zenith.test'))->delete(tenantUrl('zenith', "/settings/email-domains/{$acmeDomain->id}"))->assertNotFound();
    $this->actingAs(account('admin.ada@acme.test'))->delete(tenantUrl('acme', "/settings/email-domains/{$acmeDomain->id}"))->assertRedirect();

    expect(TenantEmailDomain::query()->count())->toBe(0);
});

it('SU1: needs tenant-settings.manage', function () {
    $this->actingAs(account('planner.pia@acme.test'))->get(tenantUrl('acme', '/settings/email-domains'))->assertForbidden();
    $this->actingAs(account('planner.pia@acme.test'))->post(tenantUrl('acme', '/settings/email-domains'), ['domain' => 'x.test'])->assertForbidden();
});

it('SU2: signs up a new address at a listed domain as a Briefer with no brands, and logs them in', function () {
    $browser = browser();
    $browser->post('/login/code/send', ['email' => 'New.Person@acme.test'])->assertSessionHas('status', CodeLoginController::SENT);

    Mail::assertQueued(LoginCodeMail::class, fn (LoginCodeMail $mail): bool => $mail->purpose === AuthCodePurpose::Signup);

    $browser->post('/login/code', ['email' => 'new.person@acme.test', 'code' => sentCode('new.person@acme.test')])
        ->assertRedirect(route('tenants.index'));
    $browser->get('/tenants')->assertRedirect(tenantUrl('acme'));
    $browser->get(tenantUrl('acme'))->assertOk();

    $user = account('new.person@acme.test');

    expect($user->name)->toBe('New Person')
        ->and($user->memberships()->sole()->status)->toBe(MembershipStatus::Active);

    inTenant('acme', function () {
        $member = memberFor('new.person@acme.test');

        expect($member->status)->toBe(MemberStatus::Active)
            ->and($member->roleName())->toBe(Role::Briefer)
            ->and($member->brands()->count())->toBe(0);
    });
});

it('SU2: creates nothing for a wrong code', function () {
    $browser = browser();
    $browser->post('/login/code/send', ['email' => 'new.person@acme.test']);
    $right = sentCode('new.person@acme.test');

    $browser->post('/login/code', ['email' => 'new.person@acme.test', 'code' => $right === '000000' ? '111111' : '000000'])
        ->assertSessionHasErrors(['code' => CodeLoginController::WRONG_CODE]);

    expect(User::query()->where('email', 'new.person@acme.test')->exists())->toBeFalse();
    expectLoggedOut($browser);
});

it('SU2: doesn\'t accept a login code as a signup code', function () {
    $code = app(LoginCodes::class)->issue('new.person@acme.test', AuthCodePurpose::Login);

    browser()->post('/login/code', ['email' => 'new.person@acme.test', 'code' => $code])
        ->assertSessionHasErrors(['code' => CodeLoginController::WRONG_CODE]);
});

it('SU2: sends nothing for a domain nobody lists, or listed by a tenant members can\'t enter', function () {
    browser()->post('/login/code/send', ['email' => 'someone@unlisted.test']);
    $this->artisan('tenant:deactivate', ['subdomain' => 'acme'])->assertSuccessful();
    browser()->post('/login/code/send', ['email' => 'new.person@acme.test']);

    Mail::assertNothingQueued();
});

it('SU3: doesn\'t add an existing account to a tenant by its domain', function () {
    $existing = User::factory()->create(['email' => 'existing@acme.test']);

    browser()->post('/login/code/send', ['email' => 'existing@acme.test']);

    Mail::assertNothingQueued();
    expect($existing->memberships()->exists())->toBeFalse();
});

it('SU4: refuses someone removed from the tenant, even after their account was closed', function () {
    browser()->post('/login/code/send', ['email' => 'closed.cleo@acme.test']);

    Mail::assertNothingQueued();
});

it('SU4: still lets someone removed from another tenant sign up here', function () {
    inTenant('zenith', fn () => Member::query()->create([
        'id' => (string) Str::uuid7(), 'name' => 'Gone Gus', 'email' => 'gone.gus@acme.test', 'status' => 'removed', 'removed_at' => now(),
    ]));

    browser()->post('/login/code/send', ['email' => 'gone.gus@acme.test']);

    Mail::assertQueued(LoginCodeMail::class, fn (LoginCodeMail $mail): bool => $mail->hasTo('gone.gus@acme.test'));
});

it('SU4: refuses a code sent before the person was removed', function () {
    $browser = browser();
    $browser->post('/login/code/send', ['email' => 'late.lou@acme.test']);
    inTenant('acme', fn () => Member::query()->create([
        'id' => (string) Str::uuid7(), 'name' => 'Late Lou', 'email' => 'late.lou@acme.test', 'status' => 'removed', 'removed_at' => now(),
    ]));

    $browser->post('/login/code', ['email' => 'late.lou@acme.test', 'code' => sentCode('late.lou@acme.test')])
        ->assertSessionHasErrors(['code' => CodeLoginController::WRONG_CODE]);

    expect(User::query()->where('email', 'late.lou@acme.test')->exists())->toBeFalse();
});
