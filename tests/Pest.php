<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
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
