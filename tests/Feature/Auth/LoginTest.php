<?php

declare(strict_types=1);

use App\Actions\Accounts\CloseAccount;
use App\Enums\LoginMethod;
use App\Http\Controllers\Auth\CodeLoginController;
use App\Http\Controllers\Auth\PasswordLoginController;
use App\Mail\LoginCodeMail;
use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Browser;

/** An unknown, a closed, a no-access and a valid address. */
function fourKindsOfAddress(): array
{
    $closed = User::query()->where('name', 'Closed Cleo')->sole();

    return [
        'unknown' => 'nobody@unlisted.test',
        'closed' => $closed->email,
        'no access' => User::factory()->create()->email,
        'valid' => 'admin.ada@acme.test',
    ];
}

it('L1: answers step one the same way for every kind of address', function () {
    $responses = collect(fourKindsOfAddress())->map(function (string $email): array {
        $response = browser()->post('/login/email', ['email' => $email]);

        return [$response->getStatusCode(), $response->headers->get('Location')];
    });

    expect($responses->unique()->count())->toBe(1)
        ->and($responses->first())->toBe([302, route('login')]);
});

it('L2: sends a code only to an address with access, and answers the same for all', function () {
    Mail::fake();

    $responses = collect([...fourKindsOfAddress(), 'superuser' => 'super.sam@briefish.test'])
        ->map(function (string $email): array {
            $response = browser()->post('/login/code/send', ['email' => $email]);
            $response->assertSessionHas('status', CodeLoginController::SENT);

            return [$response->getStatusCode(), $response->headers->get('Location')];
        });

    expect($responses->unique()->count())->toBe(1)
        ->and($responses->first())->toBe([302, route('login')]);
    Mail::assertQueuedCount(2);
    Mail::assertQueued(LoginCodeMail::class, fn (LoginCodeMail $mail): bool => $mail->hasTo('admin.ada@acme.test'));
    Mail::assertQueued(LoginCodeMail::class, fn (LoginCodeMail $mail): bool => $mail->hasTo('super.sam@briefish.test'));
});

it('L2: sends no code to an account whose only tenants members can\'t enter', function () {
    Mail::fake();
    $this->artisan('tenant:deactivate', ['subdomain' => 'zenith'])->assertSuccessful();

    browser()->post('/login/code/send', ['email' => 'admin.zed@zenith.test']);

    Mail::assertNothingQueued();
});

it('L2: sends the code from the queue as a landlord job', function () {
    Queue::fake();

    browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test']);

    Queue::assertPushed(SendQueuedMailable::class, fn (SendQueuedMailable $job): bool => $job->mailable instanceof LoginCodeMail);
});

it('L2: delivers the code email through the queue with no tenant current', function () {
    browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test']);

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1)
        ->and($messages->first()->getOriginalMessage()->getSubject())->toBe('Your '.config('app.name').' login code')
        ->and($messages->first()->toString())->toMatch('/\b\d{6}\b/');
});

it('L3, L4: logs in with the emailed code', function () {
    Mail::fake();
    $browser = browser();
    $browser->post('/login/code/send', ['email' => 'Admin.Ada@acme.test ']);

    $browser->post('/login/code', ['email' => 'admin.ada@acme.test', 'code' => sentCode('admin.ada@acme.test')])
        ->assertRedirect(route('tenants.index'));

    expectLoggedIn($browser);
});

it('L3, L4: refuses a wrong, expired, used or replaced code with the same error', function (Closure $spoil) {
    Mail::fake();
    $browser = browser();
    $browser->post('/login/code/send', ['email' => 'creator.cai@acme.test']);
    $code = sentCode('creator.cai@acme.test');

    $code = $spoil($browser, $code);

    $browser->post('/login/code', ['email' => 'creator.cai@acme.test', 'code' => $code])
        ->assertSessionHasErrors(['code' => CodeLoginController::WRONG_CODE]);
    expectLoggedOut($browser);
})->with([
    'wrong' => [fn (Browser $b, string $code): string => $code === '000000' ? '111111' : '000000'],
    'expired' => [function (Browser $b, string $code): string {
        test()->travel(16)->minutes();

        return $code;
    }],
    'used' => [function (Browser $b, string $code): string {
        $b->post('/login/code', ['email' => 'creator.cai@acme.test', 'code' => $code])->assertRedirect(route('tenants.index'));
        $b->post('/logout');

        return $code;
    }],
    'replaced' => [function (Browser $b, string $code): string {
        test()->travel(61)->seconds();
        $b->post('/login/code/send', ['email' => 'creator.cai@acme.test']);
        expect(sentCode('creator.cai@acme.test'))->not->toBe($code);

        return $code;
    }],
]);

it('L3: kills a code after 5 wrong attempts, even if the 6th is right', function () {
    Mail::fake();
    $browser = browser();
    $browser->post('/login/code/send', ['email' => 'creator.cai@acme.test']);
    $code = sentCode('creator.cai@acme.test');
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $attempt) {
        $browser->post('/login/code', ['email' => 'creator.cai@acme.test', 'code' => $wrong]);
    }

    $browser->post('/login/code', ['email' => 'creator.cai@acme.test', 'code' => $code])
        ->assertSessionHasErrors(['code' => CodeLoginController::WRONG_CODE]);
});

it('L3: stores only a hash of the code', function () {
    Mail::fake();
    browser()->post('/login/code/send', ['email' => 'creator.cai@acme.test']);

    $stored = DB::connection('landlord')->table('auth_codes')->sole();
    expect($stored->code_hash)->not->toContain(sentCode('creator.cai@acme.test'))
        ->and(strlen($stored->code_hash))->toBe(64);
});

it('L5: logs in with the right password', function () {
    browser()->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'briefish-dev-password'])
        ->assertRedirect(route('tenants.index'));
});

it('L5: gives the same error for every failed password login', function (Closure $email, string $password) {
    browser()->post('/login/password', ['email' => $email(), 'password' => $password])
        ->assertSessionHasErrors(['email' => PasswordLoginController::FAILED]);

    $this->assertGuest();
})->with([
    'wrong password' => [fn (): string => 'admin.ada@acme.test', 'not-the-password'],
    'no password set' => [fn (): string => 'invited.ivy@acme.test', 'briefish-dev-password'],
    'closed account' => [fn (): string => User::query()->where('name', 'Closed Cleo')->sole()->email, 'briefish-dev-password'],
    'unknown address' => [fn (): string => 'nobody@unlisted.test', 'briefish-dev-password'],
]);

it('L7: regenerates the session, records the login time and writes a login event', function () {
    $this->freezeSecond();
    $browser = browser();
    $browser->get('/login');
    $before = $browser->sessionId();

    $browser->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'briefish-dev-password']);

    $ada = account('admin.ada@acme.test');
    expect($browser->sessionId())->not->toBeNull()->not->toBe($before)
        ->and($ada->last_login_at?->equalTo(now()))->toBeTrue()
        ->and(LoginEvent::query()->where('user_id', $ada->id)->sole()->method)->toBe(LoginMethod::Password);
});

it('L8: returns to the page first asked for on the apex', function () {
    $browser = browser();
    $browser->get('/tenants?tab=all')->assertRedirect(route('login'));

    $browser->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'briefish-dev-password'])
        ->assertRedirect(route('tenants.index', ['tab' => 'all']));
});

it('L8: returns only to our own hosts, and otherwise to the default', function (string $intended, bool $kept) {
    $this->withSession(['url.intended' => $intended])
        ->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'briefish-dev-password'])
        ->assertRedirect($kept ? $intended : route('tenants.index'));
})->with([
    'apex path' => ['/tenants?x=1', true],
    'apex URL' => ['http://briefish.localhost:8300/profile', true],
    'tenant URL' => ['http://acme.briefish.localhost:8300/briefs/1', true],
    'tenant she can\'t enter' => ['http://zenith.briefish.localhost:8300/', false],
    'unknown tenant' => ['http://nope.briefish.localhost:8300/', false],
    'other site' => ['https://evil.test/', false],
    'protocol-relative' => ['//evil.test/x', false],
    'backslash' => ['/\\evil.test', false],
    'lookalike host' => ['http://acme.briefish.localhost.evil.test:8300/', false],
    'two labels deep' => ['http://a.b.briefish.localhost:8300/', false],
    'credentials' => ['http://user@acme.briefish.localhost:8300/', false],
    'other port' => ['http://acme.briefish.localhost:9999/', false],
    'javascript' => ['javascript:alert(1)', false],
]);

it('L9: sends a logged-in user on from the login page', function () {
    loggedInBrowser('admin.ada@acme.test')->get('/login')->assertRedirect(route('tenants.index'));
});

it('L10: logging out ends that session only', function () {
    $first = loggedInBrowser('admin.ada@acme.test');
    $second = loggedInBrowser('admin.ada@acme.test');

    $first->post('/logout')->assertRedirect(route('login'));

    expectLoggedOut($first);
    expectLoggedIn($second);
});

it('X2: a closed account can\'t log in by code or password, and its open session ends', function () {
    Mail::fake();
    $cai = account('creator.cai@acme.test');
    $open = loggedInBrowser('creator.cai@acme.test');
    $codeBrowser = browser();
    $codeBrowser->post('/login/code/send', ['email' => 'creator.cai@acme.test']);
    $code = sentCode('creator.cai@acme.test');

    app(CloseAccount::class)->handle($cai);

    expectLoggedOut($open);
    $codeBrowser->post('/login/code', ['email' => 'creator.cai@acme.test', 'code' => $code])->assertSessionHasErrors('code');
    browser()->post('/login/password', ['email' => 'creator.cai@acme.test', 'password' => 'briefish-dev-password'])->assertSessionHasErrors('email');
});
