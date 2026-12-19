<?php

declare(strict_types=1);

use App\Models\User;

it('X1: creates a new Superuser account', function () {
    $this->artisan('user:create-superuser', ['email' => 'Nina@Briefish.test', 'name' => 'Nina New'])
        ->assertSuccessful();

    $user = account('nina@briefish.test');
    expect($user->is_superuser)->toBeTrue()
        ->and($user->name)->toBe('Nina New')
        ->and($user->password)->toBeNull()
        ->and($user->memberships()->exists())->toBeFalse();
});

it('X1: makes an existing account with no memberships a Superuser, keeping its name', function () {
    User::factory()->create(['email' => 'nina@example.com', 'name' => 'Nina Old']);

    $this->artisan('user:create-superuser', ['email' => 'nina@example.com', 'name' => 'Nina New'])
        ->assertSuccessful();

    expect(account('nina@example.com'))
        ->is_superuser->toBeTrue()
        ->name->toBe('Nina Old');
});

it('X1: refuses to make a tenant member a Superuser', function () {
    $this->artisan('user:create-superuser', ['email' => 'multi.max@briefish.test', 'name' => 'Multi Max'])
        ->expectsOutputToContain('is a member of a tenant')
        ->assertFailed();

    expect(account('multi.max@briefish.test')->is_superuser)->toBeFalse();
});

it('X1: refuses an account that is already a Superuser', function () {
    $this->artisan('user:create-superuser', ['email' => 'super.sam@briefish.test', 'name' => 'Super Sam'])
        ->expectsOutputToContain('already a Superuser')
        ->assertFailed();
});

it('X1: refuses to revoke the last Superuser', function () {
    $this->artisan('user:revoke-superuser', ['email' => 'super.sam@briefish.test'])
        ->expectsOutputToContain('at least one Superuser')
        ->assertFailed();

    expect(account('super.sam@briefish.test')->is_superuser)->toBeTrue();
});

it('X1: revokes a Superuser while another remains', function () {
    $this->artisan('user:create-superuser', ['email' => 'nina@briefish.test', 'name' => 'Nina New'])->assertSuccessful();

    $this->artisan('user:revoke-superuser', ['email' => 'Super.Sam@briefish.test'])->assertSuccessful();

    expect(account('super.sam@briefish.test')->is_superuser)->toBeFalse()
        ->and(account('nina@briefish.test')->is_superuser)->toBeTrue();
});

it('X1: refuses to revoke an account that is not a Superuser', function () {
    $this->artisan('user:revoke-superuser', ['email' => 'admin.ada@acme.test'])
        ->expectsOutputToContain('not a Superuser')
        ->assertFailed();
});

it('X1: reports an unknown email when revoking', function () {
    $this->artisan('user:revoke-superuser', ['email' => 'nobody@example.com'])
        ->expectsOutputToContain('No account')
        ->assertFailed();
});
