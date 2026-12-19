<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('stores email addresses trimmed and in lower case', function () {
    $user = User::factory()->create(['email' => '  Nina.New@Example.COM ']);

    expect($user->refresh()->email)->toBe('nina.new@example.com');
});

it('refuses an email that is not normalised, even when written past the model', function () {
    DB::connection('landlord')->table('users')->insert([
        'id' => fake()->uuid(),
        'email' => 'Nina@example.com',
        'name' => 'Nina',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
})->throws(QueryException::class, 'users_email_is_normalised');

it('refuses a second account with the same email in any case', function () {
    User::factory()->create(['email' => 'nina@example.com']);

    User::factory()->create(['email' => 'NINA@example.com']);
})->throws(QueryException::class, 'users_email_unique');

it('X1: never sets the superuser flag by mass assignment', function () {
    $user = User::query()->create([
        'email' => 'nina@example.com',
        'name' => 'Nina',
        'is_superuser' => true,
    ]);

    expect($user->refresh()->is_superuser)->toBeFalse();
});
