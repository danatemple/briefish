<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

it('L6: allows one code request per minute per address, without affecting other addresses', function () {
    browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test'])->assertRedirect();
    browser()->post('/login/code/send', ['email' => 'Admin.Ada@acme.test'])->assertTooManyRequests();
    browser()->post('/login/code/send', ['email' => 'nobody@unlisted.test'])->assertRedirect();

    $this->travel(61)->seconds();
    browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test'])->assertRedirect();
});

it('L6: allows five code requests per hour per address', function () {
    foreach (range(1, 5) as $request) {
        browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test'])->assertRedirect();
        $this->travel(61)->seconds();
    }

    browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test'])->assertTooManyRequests();
});

it('L6: answers a limited unknown address exactly as a limited known one', function () {
    $responses = collect(['admin.ada@acme.test', 'nobody@unlisted.test'])->map(function (string $email): array {
        browser()->post('/login/code/send', ['email' => $email]);
        $response = browser()->post('/login/code/send', ['email' => $email]);

        return [$response->getStatusCode(), $response->getContent()];
    });

    expect($responses->unique()->count())->toBe(1)
        ->and($responses->first()[0])->toBe(429);
});

it('L6: allows ten code checks per minute per IP, across addresses', function () {
    foreach (range(1, 10) as $attempt) {
        browser()->post('/login/code', ['email' => "person{$attempt}@acme.test", 'code' => '123456'])->assertRedirect();
    }

    browser()->post('/login/code', ['email' => 'admin.ada@acme.test', 'code' => '123456'])->assertTooManyRequests();
    browser()->post('/password/reset', ['email' => 'admin.ada@acme.test', 'code' => '123456', 'password' => 'a-new-password'])->assertTooManyRequests();
});

it('L6: allows five password attempts per minute per address and IP', function () {
    foreach (range(1, 5) as $attempt) {
        browser()->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'wrong'])->assertRedirect();
    }

    browser()->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'briefish-dev-password'])->assertTooManyRequests();
    browser()->post('/login/password', ['email' => 'creator.cai@acme.test', 'password' => 'briefish-dev-password'])->assertRedirect(route('tenants.index'));
});

it('L6: limits password-reset code requests as login code requests', function () {
    browser()->post('/password/forgot', ['email' => 'admin.ada@acme.test'])->assertRedirect();
    browser()->post('/password/forgot', ['email' => 'admin.ada@acme.test'])->assertTooManyRequests();
    browser()->post('/login/code/send', ['email' => 'admin.ada@acme.test'])->assertRedirect();
});
