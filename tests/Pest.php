<?php

declare(strict_types=1);

use App\Http\Middleware\EnterTenant;
use App\Mail\LoginCodeMail;
use App\Models\Brand;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Pest\TestSuite;
use Tests\Fixtures\Models\TestWidget;
use Tests\Support\Browser;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit', 'Arch');

function tenant(string $subdomain): Tenant
{
    return Tenant::query()->where('subdomain', $subdomain)->firstOrFail();
}

/**
 * @template TResult
 *
 * @param  callable(Tenant): TResult  $callback
 * @return TResult
 */
function inTenant(string|Tenant $tenant, callable $callback): mixed
{
    $tenant = is_string($tenant) ? tenant($tenant) : $tenant;

    return $tenant->execute($callback);
}

/**
 * A base-seed account, by email: account('admin.ada@acme.test').
 */
function account(string $email): User
{
    return User::query()->where('email', $email)->firstOrFail();
}

function browser(): Browser
{
    $test = TestSuite::getInstance()->test;
    assert($test instanceof TestCase);

    return new Browser($test);
}

/** The last login or reset code queued to this address. Needs Mail::fake(). */
function sentCode(string $email): string
{
    $mail = Mail::queued(LoginCodeMail::class, fn (LoginCodeMail $mail): bool => $mail->hasTo($email))->last();

    expect($mail)->not->toBeNull("No code was sent to {$email}");

    return $mail->code;
}

/** Logs in through the real password route, as a browser would. */
function loggedInBrowser(string $email, string $password = 'briefish-dev-password'): Browser
{
    $browser = browser();
    $browser->post('/login/password', ['email' => $email, 'password' => $password])->assertRedirect();

    return $browser;
}

function expectLoggedIn(Browser $browser): void
{
    expect($browser->get('/tenants')->headers->get('Location'))->not->toBe(route('login'));
}

function expectLoggedOut(Browser $browser): void
{
    $browser->get('/tenants')->assertRedirect(route('login'));
}

function tenantUrl(string $subdomain, string $path = ''): string
{
    $app = parse_url(config()->string('app.url'));
    $port = isset($app['port']) ? ':'.$app['port'] : '';

    return ($app['scheme'] ?? 'http').'://'.$subdomain.'.'.config()->string('tenancy.apex_domain').$port.$path;
}

/** Test-only tenant routes: GET /_test/current names the current tenant, POST /_test/widgets writes to it. */
function registerTenantTestRoutes(): void
{
    Route::domain('{tenant}.'.config()->string('tenancy.apex_domain'))
        ->middleware(['web', 'auth', EnterTenant::class])
        ->group(function () {
            Route::get('/_test/current', fn () => Tenant::current()?->subdomain);
            Route::post('/_test/widgets', fn () => TestWidget::query()->create(['name' => 'widget'])->exists ? Tenant::current()?->subdomain : null);
        });
}

/** Logs in through the real code route, as a browser would. Needs Mail::fake(). */
function codeLoggedInBrowserFor(string $email): Browser
{
    $browser = browser();
    $browser->post('/login/code/send', ['email' => $email]);
    $browser->post('/login/code', ['email' => $email, 'code' => sentCode($email)])->assertRedirect();

    return $browser;
}

function acmeBrandId(string $name): string
{
    return inTenant('acme', fn (): string => Brand::query()->withoutGlobalScopes()->where('name', $name)->value('id'));
}

/** Needs the member's tenant to be current. */
function memberFor(string $email): Member
{
    return Member::query()->findOrFail(account($email)->id);
}
