<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Enums\TenantStatus;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\BaseWorldSeeder;
use Illuminate\Support\Facades\Hash;

it('provisions the template, acme and zenith, all active', function () {
    expect(Tenant::query()->orderBy('subdomain')->pluck('status', 'subdomain')->all())->toBe([
        'acme' => TenantStatus::Active,
        'template' => TenantStatus::Active,
        'zenith' => TenantStatus::Active,
    ]);
});

it('gives every active persona the shared dev password', function () {
    expect(Hash::check(BaseWorldSeeder::PASSWORD, account('admin.ada@acme.test')->password ?? ''))->toBeTrue()
        ->and(account('invited.ivy@acme.test')->password)->toBeNull();
});

it('makes Super Sam the only Superuser, with no memberships', function () {
    expect(User::query()->where('is_superuser', true)->pluck('email')->all())->toBe(['super.sam@briefish.test'])
        ->and(account('super.sam@briefish.test')->memberships()->exists())->toBeFalse();
});

it('gives each account a member row with the same id in every tenant it belongs to', function () {
    $max = account('multi.max@briefish.test');

    expect($max->memberships()->where('status', MembershipStatus::Active)->count())->toBe(2)
        ->and(inTenant('acme', fn () => Member::query()->find($max->id)?->name))->toBe('Multi Max')
        ->and(inTenant('zenith', fn () => Member::query()->find($max->id)?->name))->toBe('Multi Max');
});

it('seeds the people in each tenant', function () {
    $acme = inTenant('acme', fn () => Member::query()->orderBy('name')->pluck('status', 'name')->all());
    $zenith = inTenant('zenith', fn () => Member::query()->orderBy('name')->pluck('status', 'name')->all());

    expect($acme)->toBe([
        'Admin Ada' => MemberStatus::Active,
        'Briefer Bo' => MemberStatus::Active,
        'Closed Cleo' => MemberStatus::Removed,
        'Creator Cai' => MemberStatus::Active,
        'Freelancer Fay' => MemberStatus::Active,
        'Invited Ivy' => MemberStatus::Invited,
        'Multi Max' => MemberStatus::Active,
        'Planner Pia' => MemberStatus::Active,
    ])->and($zenith)->toBe([
        'Admin Zed' => MemberStatus::Active,
        'Multi Max' => MemberStatus::Active,
        'Planner Pia' => MemberStatus::Invited,
        'Planner Zoe' => MemberStatus::Active,
    ]);
});

it('leaves Planner Pia with a pending invitation to zenith', function () {
    expect(account('planner.pia@acme.test')->memberships()->where('tenant_id', tenant('zenith')->id)->value('status'))
        ->toBe(MembershipStatus::Pending);
});

it('closes Cleo’s account but keeps her name on acme’s member row', function () {
    $cleo = User::query()->where('name', 'Closed Cleo')->sole();

    expect($cleo->isClosed())->toBeTrue()
        ->and($cleo->email)->toBe("closed-{$cleo->id}@closed.invalid")
        ->and($cleo->password)->toBeNull()
        ->and($cleo->memberships()->exists())->toBeFalse()
        ->and(inTenant('acme', fn () => Member::query()->find($cleo->id)?->email))->toBe('closed.cleo@acme.test');
});

it('marks Freelancer Fay as a freelancer', function () {
    $fay = account('freelancer.fay@acme.test');

    expect(inTenant('acme', fn () => Member::query()->find($fay->id)?->is_freelancer))->toBeTrue();
});
