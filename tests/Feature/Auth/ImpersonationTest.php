<?php

declare(strict_types=1);

use App\Actions\Accounts\CloseAccount;
use App\Auth\Impersonation;
use App\Auth\ImpersonationRules;
use App\Enums\LoginMethod;
use App\Http\Middleware\RefuseWhileImpersonating;
use App\Models\ImpersonationToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Browser;

const JSON = ['Accept' => 'application/json'];

function requestLink(Browser $admin, string $subdomain, string $targetEmail): TestResponse
{
    return $admin->post(tenantUrl($subdomain, '/people/'.account($targetEmail)->id.'/impersonation-link'), [], JSON);
}

function linkFor(Browser $admin, string $subdomain, string $targetEmail): string
{
    return requestLink($admin, $subdomain, $targetEmail)->assertOk()->json('url');
}

function impersonating(string $adminEmail, string $subdomain, string $targetEmail): Browser
{
    $browser = loggedInBrowser($adminEmail);
    $url = linkFor($browser, $subdomain, $targetEmail);
    $browser->post($url)->assertRedirect(tenantUrl($subdomain));

    return $browser;
}

function currentUserId(Browser $browser, string $subdomain): ?string
{
    $id = null;
    $browser->get(tenantUrl($subdomain))->assertOk()->assertInertia(function (AssertableInertia $page) use (&$id) {
        $id = $page->toArray()['props']['auth']['user']['id'];
    });

    return $id;
}

it('IM1: lets a Tenant Admin impersonate non-admins of their tenant, and a Superuser anyone there', function (string $admin, string $target) {
    requestLink(loggedInBrowser($admin), 'acme', $target)->assertOk();
})->with([
    ['admin.ada@acme.test', 'creator.cai@acme.test'],
    ['admin.ada@acme.test', 'planner.pia@acme.test'],
    ['admin.ada@acme.test', 'briefer.bo@acme.test'],
    ['admin.ada@acme.test', 'invited.ivy@acme.test'],
    ['super.sam@briefish.test', 'admin.ada@acme.test'],
    ['super.sam@briefish.test', 'creator.cai@acme.test'],
]);

it('IM1: refuses the pairs the rules don\'t allow', function (string $admin, string $subdomain, string $target, string $refusal, ?Closure $setUp) {
    $setUp?->__invoke();

    requestLink(loggedInBrowser($admin), $subdomain, $target)->assertStatus(422)->assertJsonPath('errors.action.0', $refusal);

    expect(ImpersonationToken::query()->count())->toBe(0);
})->with([
    'yourself' => ['admin.ada@acme.test', 'acme', 'admin.ada@acme.test', ImpersonationRules::SELF, null],
    'another Tenant Admin' => ['admin.ada@acme.test', 'acme', 'planner.pia@acme.test', ImpersonationRules::TENANT_ADMIN,
        fn () => inTenant('acme', fn () => memberFor('planner.pia@acme.test')->syncRoles('tenant_admin'))],
    'a Superuser' => ['super.sam@briefish.test', 'acme', 'creator.cai@acme.test', ImpersonationRules::SUPERUSER,
        fn () => account('creator.cai@acme.test')->forceFill(['is_superuser' => true])->save()],
    'someone yet to accept' => ['admin.zed@zenith.test', 'zenith', 'planner.pia@acme.test', ImpersonationRules::CANT_ENTER, null],
]);

it('IM1: refuses anyone without people.impersonate, and members of other tenants', function () {
    requestLink(loggedInBrowser('planner.pia@acme.test'), 'acme', 'creator.cai@acme.test')->assertForbidden();
    requestLink(loggedInBrowser('admin.ada@acme.test'), 'acme', 'admin.zed@zenith.test')->assertNotFound();
});

it('IM2: issues a single link valid for 5 minutes, storing only a hash of its token', function () {
    $this->freezeTime();
    $url = linkFor(loggedInBrowser('admin.ada@acme.test'), 'acme', 'creator.cai@acme.test');
    $token = basename($url);
    $record = ImpersonationToken::query()->sole();

    expect($url)->toBe(route('impersonation.show', ['token' => $token]))
        ->and($record->token_hash)->toBe(hash('sha256', $token))
        ->and($record->token_hash)->not->toContain($token)
        ->and($record->expires_at->toIso8601String())->toBe(now()->addMinutes(5)->toIso8601String())
        ->and([$record->issued_by, $record->target_user_id, $record->tenant_id])
        ->toBe([account('admin.ada@acme.test')->id, account('creator.cai@acme.test')->id, tenant('acme')->id]);
});

it('IM3: shows a confirmation page that uses nothing up, and the POST uses the token once', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $url = linkFor($ada, 'acme', 'creator.cai@acme.test');

    $ada->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('impersonation/confirm')
        ->where('targetName', 'Creator Cai')
        ->where('tenantName', 'Acme'));
    $ada->get($url)->assertOk();

    expect(ImpersonationToken::query()->sole()->consumed_at)->toBeNull();

    $ada->post($url)->assertRedirect(tenantUrl('acme'));
    expect(ImpersonationToken::query()->sole()->consumed_at)->not->toBeNull();

    $again = loggedInBrowser('admin.ada@acme.test');
    $again->get($url)->assertNotFound();
    $again->post($url)->assertNotFound();
});

it('IM3: refuses an expired link', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $url = linkFor($ada, 'acme', 'creator.cai@acme.test');

    $this->travel(Impersonation::LINK_MINUTES)->minutes();
    $this->travel(1)->second();

    $ada->get($url)->assertNotFound();
    $ada->post($url)->assertNotFound();
});

it('IM3: works only in the session of whoever issued it', function () {
    $url = linkFor(loggedInBrowser('admin.ada@acme.test'), 'acme', 'creator.cai@acme.test');

    $sam = loggedInBrowser('super.sam@briefish.test');
    $sam->get($url)->assertNotFound();
    $sam->post($url)->assertNotFound();
    browser()->post($url)->assertRedirect(route('login'));

    expect(ImpersonationToken::query()->sole()->consumed_at)->toBeNull();
});

it('IM4: turns the session into one as the target, recording the real person', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $adaSession = $ada->sessionId();
    $url = linkFor($ada, 'acme', 'creator.cai@acme.test');

    $ada->post($url);

    expect(currentUserId($ada, 'acme'))->toBe(account('creator.cai@acme.test')->id)
        ->and($ada->sessionId())->not->toBe($adaSession)
        ->and(DB::table('sessions')->where('user_id', account('admin.ada@acme.test')->id)->exists())->toBeFalse();

    $ada->get(tenantUrl('acme'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('impersonation.impersonatorName', 'Admin Ada')
        ->where('impersonation.endsAt', null));
});

it('IM4: records an impersonation login for the target without touching their last login', function () {
    $before = account('creator.cai@acme.test')->last_login_at;

    impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');

    $cai = account('creator.cai@acme.test');
    expect($cai->loginEvents()->latest('created_at')->first()?->method)->toBe(LoginMethod::Impersonation)
        ->and($cai->last_login_at?->equalTo($before))->toBeTrue();
});

it('IM4: keeps the session to its tenant, the picker included', function () {
    $sam = impersonating('super.sam@briefish.test', 'acme', 'multi.max@briefish.test');

    $sam->get(tenantUrl('zenith'))->assertNotFound();
    $sam->get('/tenants')->assertRedirect(tenantUrl('acme'));
    $sam->get(tenantUrl('acme'))->assertOk();
});

it('IM4: refuses acting for the account or impersonating again', function () {
    $sam = impersonating('super.sam@briefish.test', 'acme', 'admin.ada@acme.test');
    $invitation = account('planner.pia@acme.test')->memberships()->where('status', 'pending')->sole();

    $sam->post(route('invitations.accept', $invitation))->assertForbidden();
    $sam->post(route('invitations.decline', $invitation))->assertForbidden();
    $sam->post('/profile', ['_method' => 'PATCH', 'name' => 'Changed', 'email_digest' => false])->assertForbidden();
    $sam->put('/profile/password', ['current_password' => 'briefish-dev-password', 'password' => 'a-new-password-1'])->assertForbidden();
    requestLink($sam, 'acme', 'creator.cai@acme.test')->assertForbidden()->assertJsonPath('message', RefuseWhileImpersonating::MESSAGE);

    expect(account('admin.ada@acme.test')->name)->toBe('Admin Ada')
        ->and(ImpersonationToken::query()->count())->toBe(1);
});

it('IM4: refuses opening a link while impersonating', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $url = linkFor($ada, 'acme', 'briefer.bo@acme.test');

    $sam = impersonating('super.sam@briefish.test', 'acme', 'creator.cai@acme.test');

    $sam->get($url)->assertForbidden();
    $sam->post($url)->assertForbidden();
});

it('IM4: re-checks the rules when the link is used', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $url = linkFor($ada, 'acme', 'creator.cai@acme.test');
    app(CloseAccount::class)->handle(account('creator.cai@acme.test'));
    $url2 = linkFor($ada, 'acme', 'briefer.bo@acme.test');
    inTenant('acme', fn () => memberFor('briefer.bo@acme.test')->syncRoles('tenant_admin'));

    $ada->post($url)->assertNotFound();
    $ada->post($url2)->assertSessionHasErrors(['action' => ImpersonationRules::TENANT_ADMIN]);

    expect(currentUserId($ada, 'acme'))->toBe(account('admin.ada@acme.test')->id);
});

it('IM5: ends the impersonated session by its route, logging it out', function () {
    $ada = impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');

    $ada->post(route('impersonation.end'))->assertRedirect(route('login'));

    expectLoggedOut($ada);
});

it('IM5: has no end route for a session that isn\'t impersonating', function () {
    loggedInBrowser('admin.ada@acme.test')->post(route('impersonation.end'))->assertNotFound();
});

it('IM5: ends an impersonated session 2 hours after it started, in production', function () {
    $this->freezeTime();
    $ada = impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');
    app()->detectEnvironment(fn (): string => 'production');

    $ada->get(tenantUrl('acme'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('impersonation.endsAt', now()->addMinutes(Impersonation::SESSION_MINUTES)->toIso8601String()));

    $this->travel(Impersonation::SESSION_MINUTES - 1)->minutes();
    $ada->get(tenantUrl('acme'))->assertOk();

    $this->travel(2)->minutes();
    $ada->get(tenantUrl('acme'))->assertRedirect(route('login'));
    expectLoggedOut($ada);
});

it('IM5: has no time limit outside production', function () {
    $ada = impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');

    $this->travel(5)->hours();

    $ada->get(tenantUrl('acme'))->assertOk();
});

it('ends the impersonated session once the real person\'s account is closed', function () {
    $ada = impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');

    app(CloseAccount::class)->handle(account('admin.ada@acme.test'));

    $ada->get(tenantUrl('acme'))->assertRedirect(route('login'));
});

it('IM6: shares no impersonation prop in an ordinary session', function () {
    loggedInBrowser('admin.ada@acme.test')->get(tenantUrl('acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('impersonation', null));
});

it('X3: deletes impersonation tokens issued by or for a closed account', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    linkFor($ada, 'acme', 'creator.cai@acme.test');
    linkFor($ada, 'acme', 'briefer.bo@acme.test');

    app(CloseAccount::class)->handle(account('creator.cai@acme.test'));
    expect(ImpersonationToken::query()->count())->toBe(1);

    app(CloseAccount::class)->handle(account('admin.ada@acme.test'));
    expect(ImpersonationToken::query()->count())->toBe(0);
});
