<?php

declare(strict_types=1);

use App\Enums\MemberStatus;
use App\Jobs\CopyAccountName;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

it('X4: shows your own profile', function () {
    $this->actingAs(account('creator.cai@acme.test'))->get(route('profile.show'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('profile/edit')
        ->where('profile.name', 'Creator Cai')
        ->where('profile.email', 'creator.cai@acme.test')
        ->where('profile.emailDigest', true)
        ->where('profile.hasPassword', true)
        ->where('profile.lastLoginAt', fn (string $at): bool => str_starts_with($at, '2026-01-05')));
});

it('X4: changes your name and email-digest preference', function () {
    $this->actingAs(account('creator.cai@acme.test'))
        ->patch(route('profile.update'), ['name' => 'Creator Caitlin', 'email_digest' => false])
        ->assertRedirect(route('profile.show'));

    $cai = account('creator.cai@acme.test');
    expect($cai->name)->toBe('Creator Caitlin')
        ->and($cai->email_digest)->toBeFalse();
});

it('X4: doesn\'t change the email address or the Superuser flag', function () {
    $this->actingAs(account('creator.cai@acme.test'))
        ->patch(route('profile.update'), ['name' => 'Creator Cai', 'email_digest' => true, 'email' => 'new@acme.test', 'is_superuser' => true])
        ->assertRedirect();

    $cai = account('creator.cai@acme.test');
    expect($cai->is_superuser)->toBeFalse();
});

it('X5: copies a new name to every tenant the person is in, including one they are invited to', function () {
    $this->actingAs(account('planner.pia@acme.test'))
        ->patch(route('profile.update'), ['name' => 'Planner Piadora', 'email_digest' => true])
        ->assertRedirect();

    expect(inTenant('acme', fn (): string => memberFor('planner.pia@acme.test')->name))->toBe('Planner Piadora')
        ->and(inTenant('zenith', fn (): array => [memberFor('planner.pia@acme.test')->name, memberFor('planner.pia@acme.test')->status]))
        ->toBe(['Planner Piadora', MemberStatus::Invited]);
});

it('X5: copies the name as a job in each tenant', function () {
    Queue::fake();

    $this->actingAs(account('multi.max@briefish.test'))->patch(route('profile.update'), ['name' => 'Multi Maxine', 'email_digest' => true]);

    Queue::assertPushed(CopyAccountName::class, 2);
    expect(inTenant('zenith', fn (): string => memberFor('multi.max@briefish.test')->name))->toBe('Multi Max');
});

it('needs a login', function () {
    $this->get(route('profile.show'))->assertRedirect(route('login'));
    $this->patch(route('profile.update'), ['name' => 'X', 'email_digest' => true])->assertRedirect(route('login'));
});
