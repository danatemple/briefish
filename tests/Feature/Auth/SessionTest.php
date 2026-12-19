<?php

declare(strict_types=1);

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

it('S1: puts the session cookie on the parent domain, with no remember-me cookie', function () {
    $response = browser()->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'briefish-dev-password']);

    $names = collect($response->headers->getCookies())->map->getName();
    expect($response->getCookie(config('session.cookie'), decrypt: false)?->getDomain())->toBe('.briefish.localhost')
        ->and($names->filter(fn (string $name): bool => str_starts_with($name, 'remember_')))->toBeEmpty();
});

it('S1: ends a session after 48 hours without a request', function () {
    $browser = loggedInBrowser('admin.ada@acme.test');

    $this->travel(48 * 60 + 1)->minutes();

    $browser->get('/tenants')->assertRedirect(route('login'));
});

it('S1: keeps a session alive while it is used', function () {
    $browser = loggedInBrowser('admin.ada@acme.test');

    foreach (range(1, 3) as $day) {
        $this->travel(47)->hours();
        $browser->get('/tenants')->assertOk();
    }
});

it('S2: answers an Inertia request without a session with 401, not a redirect', function () {
    browser()->get('/tenants', ['X-Inertia' => 'true'])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Your session has ended. Log in again to carry on.');
});

it('S2: answers an Inertia request that fails CSRF with 401', function () {
    Route::domain(config('tenancy.apex_domain'))->middleware('web')
        ->post('/_test/csrf', fn () => throw new TokenMismatchException);

    browser()->post('/_test/csrf', [], ['X-Inertia' => 'true'])->assertUnauthorized();
    browser()->post('/_test/csrf')->assertStatus(419);
});

it('S2: redirects a normal request without a session to login', function () {
    browser()->get('/tenants')->assertRedirect(route('login'));
});
