<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\UserIdentity;
use Illuminate\Database\QueryException;

it('allows one membership per account and tenant', function () {
    Membership::query()->create([
        'user_id' => account('admin.zed@zenith.test')->id,
        'tenant_id' => tenant('acme')->id,
        'status' => MembershipStatus::Pending,
    ]);

    Membership::query()->create([
        'user_id' => account('admin.zed@zenith.test')->id,
        'tenant_id' => tenant('acme')->id,
        'status' => MembershipStatus::Active,
    ]);
})->throws(QueryException::class, 'unique');

it('links an outside identity to one account only', function () {
    $identity = [
        'provider' => 'microsoft',
        'provider_tenant' => 'contoso',
        'provider_subject' => 'subject-1',
    ];

    UserIdentity::query()->create([...$identity, 'user_id' => account('admin.ada@acme.test')->id]);

    UserIdentity::query()->create([...$identity, 'user_id' => account('creator.cai@acme.test')->id]);
})->throws(QueryException::class, 'unique');
