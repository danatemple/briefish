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

/** The admin issues the link in their own browser and opens it in a private window, which is returned. */
function impersonating(string $adminEmail, string $subdomain, string $targetEmail): Browser
{
    $url = linkFor(loggedInBrowser($adminEmail), $subdomain, $targetEmail);
    $privateWindow = browser();
    $privateWindow->post($url)->assertRedirect(tenantUrl($subdomain));

    return $privateWindow;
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
    $url = linkFor(loggedInBrowser('admin.ada@acme.test'), 'acme', 'creator.cai@acme.test');
    $privateWindow = browser();

    $privateWindow->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('impersonation/confirm')
        ->where('targetName', 'Creator Cai')
        ->where('tenantName', 'Acme')
        ->where('replacesSession', false));
    $privateWindow->get($url)->assertOk();

    expect(ImpersonationToken::query()->sole()->consumed_at)->toBeNull();

    $privateWindow->post($url)->assertRedirect(tenantUrl('acme'));
    expect(ImpersonationToken::query()->sole()->consumed_at)->not->toBeNull();

    $another = browser();
    $another->get($url)->assertNotFound();
    $another->post($url)->assertNotFound();
});

it('IM3: refuses an expired link', function () {
    $url = linkFor(loggedInBrowser('admin.ada@acme.test'), 'acme', 'creator.cai@acme.test');

    $this->travel(Impersonation::LINK_MINUTES)->minutes();
    $this->travel(1)->second();

    browser()->get($url)->assertNotFound();
    browser()->post($url)->assertNotFound();
});

it('IM4: starts a session as the target in a private window, leaving the admin\'s own session as it was', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $adaSession = $ada->sessionId();
    $privateWindow = browser();

    $privateWindow->post(linkFor($ada, 'acme', 'creator.cai@acme.test'));

    expect(currentUserId($privateWindow, 'acme'))->toBe(account('creator.cai@acme.test')->id)
        ->and(currentUserId($ada, 'acme'))->toBe(account('admin.ada@acme.test')->id)
        ->and($ada->sessionId())->toBe($adaSession);

    $privateWindow->get(tenantUrl('acme'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('impersonation.impersonatorName', 'Admin Ada')
        ->where('impersonation.endsAt', null));
    $ada->get(tenantUrl('acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('impersonation', null));
});

it('IM4: says when the link was opened in a logged-in window, and replaces that session if used there', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $url = linkFor($ada, 'acme', 'creator.cai@acme.test');

    $ada->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('replacesSession', true));
    $ada->post($url)->assertRedirect(tenantUrl('acme'));

    expect(currentUserId($ada, 'acme'))->toBe(account('creator.cai@acme.test')->id)
        ->and(DB::table('sessions')->where('user_id', account('admin.ada@acme.test')->id)->exists())->toBeFalse();
});

it('IM4: records an impersonation login for the target without touching their last login', function () {
    $before = account('creator.cai@acme.test')->last_login_at;

    impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');

    $cai = account('creator.cai@acme.test');
    expect($cai->loginEvents()->latest('created_at')->first()?->method)->toBe(LoginMethod::Impersonation)
        ->and($cai->last_login_at?->equalTo($before))->toBeTrue();
});

it('IM4: keeps the session to its tenant, the picker included', function () {
    $privateWindow = impersonating('super.sam@briefish.test', 'acme', 'multi.max@briefish.test');

    $privateWindow->get(tenantUrl('zenith'))->assertNotFound();
    $privateWindow->get('/tenants')->assertRedirect(tenantUrl('acme'));
    $privateWindow->get(tenantUrl('acme'))->assertOk();
});

it('IM4: refuses acting for the account or impersonating again', function () {
    $privateWindow = impersonating('super.sam@briefish.test', 'acme', 'admin.ada@acme.test');
    $invitation = account('planner.pia@acme.test')->memberships()->where('status', 'pending')->sole();

    $privateWindow->post(route('invitations.accept', $invitation))->assertForbidden();
    $privateWindow->post(route('invitations.decline', $invitation))->assertForbidden();
    $privateWindow->post('/profile', ['_method' => 'PATCH', 'name' => 'Changed', 'email_digest' => false])->assertForbidden();
    $privateWindow->put('/profile/password', ['current_password' => 'briefish-dev-password', 'password' => 'a-new-password-1'])->assertForbidden();
    requestLink($privateWindow, 'acme', 'creator.cai@acme.test')->assertForbidden()->assertJsonPath('message', RefuseWhileImpersonating::MESSAGE);

    expect(account('admin.ada@acme.test')->name)->toBe('Admin Ada')
        ->and(ImpersonationToken::query()->count())->toBe(1);
});

it('IM4: refuses opening a link while impersonating', function () {
    $url = linkFor(loggedInBrowser('admin.ada@acme.test'), 'acme', 'briefer.bo@acme.test');

    $privateWindow = impersonating('super.sam@briefish.test', 'acme', 'creator.cai@acme.test');

    $privateWindow->get($url)->assertForbidden();
    $privateWindow->post($url)->assertForbidden();
});

it('IM4: re-checks the rules when the link is used', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $url = linkFor($ada, 'acme', 'creator.cai@acme.test');
    app(CloseAccount::class)->handle(account('creator.cai@acme.test'));
    $url2 = linkFor($ada, 'acme', 'briefer.bo@acme.test');
    inTenant('acme', fn () => memberFor('briefer.bo@acme.test')->syncRoles('tenant_admin'));

    $privateWindow = browser();
    $privateWindow->post($url)->assertNotFound();
    $privateWindow->post($url2)->assertSessionHasErrors(['action' => ImpersonationRules::TENANT_ADMIN]);

    expectLoggedOut($privateWindow);
});

it('IM5: ends the impersonated session by its route, logging out only that window', function () {
    $ada = loggedInBrowser('admin.ada@acme.test');
    $privateWindow = browser();
    $privateWindow->post(linkFor($ada, 'acme', 'creator.cai@acme.test'));

    $privateWindow->post(route('impersonation.end'))->assertRedirect(route('login'));

    expectLoggedOut($privateWindow);
    expect(currentUserId($ada, 'acme'))->toBe(account('admin.ada@acme.test')->id);
});

it('limits how often links can be tried', function () {
    $privateWindow = browser();
    $guess = route('impersonation.show', ['token' => str_repeat('a', 64)]);

    foreach (range(1, 20) as $attempt) {
        $privateWindow->get($guess)->assertNotFound();
    }

    $privateWindow->get($guess)->assertTooManyRequests();
});

it('IM5: has no end route for a session that isn\'t impersonating', function () {
    loggedInBrowser('admin.ada@acme.test')->post(route('impersonation.end'))->assertNotFound();
});

it('IM5: ends an impersonated session 2 hours after it started, in production', function () {
    $this->freezeTime();
    $privateWindow = impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');
    app()->detectEnvironment(fn (): string => 'production');

    $privateWindow->get(tenantUrl('acme'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('impersonation.endsAt', now()->addMinutes(Impersonation::SESSION_MINUTES)->toIso8601String()));

    $this->travel(Impersonation::SESSION_MINUTES - 1)->minutes();
    $privateWindow->get(tenantUrl('acme'))->assertOk();

    $this->travel(2)->minutes();
    $privateWindow->get(tenantUrl('acme'))->assertRedirect(route('login'));
    expectLoggedOut($privateWindow);
});

it('IM5: has no time limit outside production', function () {
    $privateWindow = impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');

    $this->travel(5)->hours();

    $privateWindow->get(tenantUrl('acme'))->assertOk();
});

it('ends the impersonated session once the real person\'s account is closed', function () {
    $privateWindow = impersonating('admin.ada@acme.test', 'acme', 'creator.cai@acme.test');

    app(CloseAccount::class)->handle(account('admin.ada@acme.test'));

    $privateWindow->get(tenantUrl('acme'))->assertRedirect(route('login'));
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
