<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\CodeLoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Browser;

beforeEach(fn () => Mail::fake());

function codeLoggedInBrowser(string $email): Browser
{
    $browser = browser();
    $browser->post('/login/code/send', ['email' => $email]);
    $browser->post('/login/code', ['email' => $email, 'code' => sentCode($email)])->assertRedirect();

    return $browser;
}

it('S3: needs a new password of at least 10 characters', function () {
    $browser = loggedInBrowser('admin.ada@acme.test');

    $browser->put('/profile/password', ['current_password' => 'briefish-dev-password', 'password' => '123456789'])
        ->assertSessionHasErrors('password');
    $browser->put('/profile/password', ['current_password' => 'briefish-dev-password', 'password' => '1234567890'])
        ->assertSessionHasNoErrors();
});

it('S4: resets a password by emailed code, ends every session and logs nobody in', function () {
    $elsewhere = loggedInBrowser('admin.ada@acme.test');
    $browser = browser();
    $browser->post('/password/forgot', ['email' => 'admin.ada@acme.test'])->assertSessionHas('status', CodeLoginController::SENT);

    $browser->post('/password/reset', ['email' => 'admin.ada@acme.test', 'code' => sentCode('admin.ada@acme.test'), 'password' => 'a-brand-new-password'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', PasswordResetController::RESET);

    $browser->get('/tenants')->assertRedirect(route('login'));
    $elsewhere->get('/tenants')->assertRedirect(route('login'));
    loggedInBrowser('admin.ada@acme.test', 'a-brand-new-password')->get('/tenants')->assertOk();
});

it('S4: sends a reset code only to an address with access, answering the same for any address', function () {
    $responses = collect(['admin.ada@acme.test', 'nobody@acme.test'])->map(function (string $email): array {
        $response = browser()->post('/password/forgot', ['email' => $email]);
        $response->assertSessionHas('status', CodeLoginController::SENT);

        return [$response->getStatusCode(), $response->headers->get('Location')];
    });

    expect($responses->unique()->count())->toBe(1);
    Mail::assertQueuedCount(1);
});

it('S4: refuses a wrong, expired or login code with the generic error', function (Closure $codeFor) {
    browser()->post('/password/forgot', ['email' => 'admin.ada@acme.test']);

    browser()->post('/password/reset', ['email' => 'admin.ada@acme.test', 'code' => $codeFor(), 'password' => 'a-brand-new-password'])
        ->assertSessionHasErrors(['code' => CodeLoginController::WRONG_CODE]);

    expect(Hash::check('briefish-dev-password', account('admin.ada@acme.test')->password ?? ''))->toBeTrue();
})->with([
    'wrong' => [fn (): string => sentCode('admin.ada@acme.test') === '000000' ? '111111' : '000000'],
    'expired' => [function (): string {
        test()->travel(16)->minutes();

        return sentCode('admin.ada@acme.test');
    }],
    'a login code' => [function (): string {
        test()->travel(61)->seconds();
        browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test']);

        return sentCode('admin.ada@acme.test');
    }],
]);

it('S5: needs the current password to change it', function (array $current) {
    loggedInBrowser('admin.ada@acme.test')
        ->put('/profile/password', [...$current, 'password' => 'a-brand-new-password'])
        ->assertSessionHasErrors('current_password');
})->with([
    'missing' => [[]],
    'wrong' => [['current_password' => 'not-my-password']],
]);

it('S5: lets an account with no password set one within 15 minutes of a code login', function () {
    $browser = codeLoggedInBrowser('invited.ivy@acme.test');

    $this->travel(14)->minutes();
    $browser->put('/profile/password', ['password' => 'ivys-first-password'])->assertSessionHasNoErrors();

    loggedInBrowser('invited.ivy@acme.test', 'ivys-first-password')->get('/tenants')->assertOk();
});

it('S5: refuses a first password more than 15 minutes after the code login', function () {
    $browser = codeLoggedInBrowser('invited.ivy@acme.test');

    $this->travel(16)->minutes();
    $browser->put('/profile/password', ['password' => 'ivys-first-password'])->assertSessionHasErrors('password');

    expect(account('invited.ivy@acme.test')->password)->toBeNull();
});

it('S6: changing the password ends the user\'s other sessions, not this one', function () {
    $here = loggedInBrowser('admin.ada@acme.test');
    $elsewhere = loggedInBrowser('admin.ada@acme.test');
    $someoneElse = loggedInBrowser('creator.cai@acme.test');

    $here->put('/profile/password', ['current_password' => 'briefish-dev-password', 'password' => 'a-brand-new-password'])
        ->assertSessionHasNoErrors();

    $here->get('/tenants')->assertOk();
    $elsewhere->get('/tenants')->assertRedirect(route('login'));
    $someoneElse->get('/tenants')->assertOk();
});
