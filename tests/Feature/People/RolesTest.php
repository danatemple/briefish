<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Member;
use App\Models\TenantPermission;
use App\Models\TenantRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

/** @return array<string, list<string>> */
function grantsInCurrentTenant(): array
{
    return TenantRole::query()->with('permissions')->orderBy('name')->get()
        ->mapWithKeys(fn (TenantRole $role): array => [
            $role->name => $role->permissions->pluck('name')->sort()->values()->all(),
        ])
        ->all();
}

/** @return list<string> */
function permissionValues(Permission ...$permissions): array
{
    return array_map(fn (Permission $permission): string => $permission->value, $permissions);
}

it('R1: seeds every tenant with the roles and permissions defined in code', function (string $subdomain) {
    $expected = collect(Role::cases())
        ->sortBy(fn (Role $role): string => $role->value)
        ->mapWithKeys(fn (Role $role): array => [$role->value => collect(permissionValues(...$role->permissions()))->sort()->values()->all()])
        ->all();

    inTenant($subdomain, function () use ($expected) {
        expect(grantsInCurrentTenant())->toBe($expected)
            ->and(TenantPermission::query()->orderBy('name')->pluck('name')->all())
            ->toBe(collect(permissionValues(...Permission::cases()))->sort()->values()->all());
    });
})->with(['template', 'acme', 'zenith']);

it('R1: brings a tenant back to the mapping in code on the next migration run', function () {
    inTenant('acme', function () {
        TenantRole::findByName(Role::Planner->value)->revokePermissionTo(Permission::WorkEdit->value);
        TenantRole::findByName(Role::Briefer->value)->givePermissionTo(TenantPermission::create(['name' => 'stale.permission']));
    });

    $this->artisan('tenants:migrate')->assertSuccessful();

    inTenant('acme', function () {
        expect(grantsInCurrentTenant()['planner'])->toContain(Permission::WorkEdit->value)
            ->and(grantsInCurrentTenant()['briefer'])->toBe(collect(permissionValues(...Role::Briefer->permissions()))->sort()->values()->all())
            ->and(TenantPermission::query()->where('name', 'stale.permission')->exists())->toBeFalse();
    });
});

it('R2: matches the permission-parity snapshot', function () {
    expect(inTenant('acme', fn (): array => grantsInCurrentTenant()))->toMatchSnapshot();
});

it('gives each seeded member their role, and none to a removed one', function () {
    inTenant('acme', function () {
        $roles = Member::query()->get()->mapWithKeys(fn (Member $member): array => [$member->email => $member->roleName()]);

        expect($roles->all())->toMatchArray([
            'admin.ada@acme.test' => Role::TenantAdmin,
            'planner.pia@acme.test' => Role::Planner,
            'creator.cai@acme.test' => Role::Creator,
            'freelancer.fay@acme.test' => Role::Creator,
            'briefer.bo@acme.test' => Role::Briefer,
            'invited.ivy@acme.test' => Role::Creator,
            'multi.max@briefish.test' => Role::Planner,
        ])->and($roles->filter()->count())->toBe(7);
    });

    expect(inTenant('zenith', fn () => Member::query()->findOrFail(account('multi.max@briefish.test')->id)->roleName()))->toBe(Role::Creator);
});

it('R3: lets a member do exactly what their role allows in the current tenant', function () {
    $cai = account('creator.cai@acme.test');

    inTenant('acme', function () use ($cai) {
        foreach (Permission::cases() as $permission) {
            expect(Gate::forUser($cai)->allows($permission))
                ->toBe(in_array($permission, Role::Creator->permissions(), true), $permission->value);
        }
    });
});

it('R3: grants nothing outside any tenant, or in a tenant the account is no member of', function () {
    $ada = account('admin.ada@acme.test');

    expect(Gate::forUser($ada)->allows(Permission::PeopleManage))->toBeFalse()
        ->and(inTenant('zenith', fn (): bool => Gate::forUser($ada)->allows(Permission::PeopleManage)))->toBeFalse();
});

it('R3: lets a Superuser pass every permission check inside a tenant except time.register', function () {
    $sam = account('super.sam@briefish.test');

    inTenant('zenith', function () use ($sam) {
        foreach (Permission::cases() as $permission) {
            expect(Gate::forUser($sam)->allows($permission))->toBe($permission !== Permission::TimeRegister, $permission->value);
        }
    });

    expect(Gate::forUser($sam)->allows(Permission::PeopleManage))->toBeFalse();
});

it('R3: grants nothing to a member who has been removed, even if a role is left on them', function () {
    $cai = account('creator.cai@acme.test');

    inTenant('acme', function () use ($cai) {
        Member::query()->whereKey($cai->id)->update(['status' => 'removed']);

        expect(Gate::forUser($cai)->allows(Permission::ProjectsView))->toBeFalse();
    });
});

it('R3: leaves abilities that are not permissions to their own definitions', function () {
    Gate::define('something-else', fn (): bool => true);

    expect(Gate::forUser(account('briefer.bo@acme.test'))->allows('something-else'))->toBeTrue();
});

it('C4: keeps the permissions each tenant has loaded and cached to that tenant', function () {
    $acmeId = inTenant('acme', fn (): int => TenantPermission::findByName(Permission::AuditView->value)->id);

    $zenithId = inTenant('zenith', function (): int {
        DB::connection('tenant')->table('permissions')->where('name', Permission::AuditView->value)->delete();

        return DB::connection('tenant')->table('permissions')->insertGetId(['name' => Permission::AuditView->value, 'guard_name' => 'web']);
    });

    expect($zenithId)->not->toBe($acmeId)
        ->and(inTenant('zenith', fn (): int => TenantPermission::findByName(Permission::AuditView->value)->id))->toBe($zenithId)
        ->and(inTenant('acme', fn (): int => TenantPermission::findByName(Permission::AuditView->value)->id))->toBe($acmeId);
});

it('R5: shares the member\'s permission names with Inertia pages in the tenant', function () {
    $this->actingAs(account('creator.cai@acme.test'))
        ->get(tenantUrl('acme'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tenant/home')
            ->where('permissions', permissionValues(...array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => in_array($permission, Role::Creator->permissions(), true),
            ))));
});

it('R5: shares no permissions outside a tenant', function () {
    $this->actingAs(account('multi.max@briefish.test'))
        ->get('/tenants')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('permissions', []));
});
