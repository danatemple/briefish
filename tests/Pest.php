<?php

declare(strict_types=1);

use App\Mail\LoginCodeMail;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Pest\TestSuite;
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
