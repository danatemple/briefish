<?php

declare(strict_types=1);

use App\Actions\People\ChangeMemberRole;
use App\Actions\People\TenantAdmins;
use App\Enums\MemberStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Models\Member;
use Illuminate\Support\Facades\Gate;

function acmeMember(string $email): Member
{
    return Member::query()->findOrFail(account($email)->id);
}

function changeRole(string $actorEmail, string $memberEmail, Role $role): void
{
    app(ChangeMemberRole::class)->handle(account($actorEmail), acmeMember($memberEmail), $role);
}

it('changes a member\'s role and what they may do from then on', function () {
    $cai = account('creator.cai@acme.test');

    inTenant('acme', function () use ($cai) {
        expect(Gate::forUser($cai)->allows(Permission::WorkEdit))->toBeFalse();

        changeRole('admin.ada@acme.test', 'creator.cai@acme.test', Role::Planner);

        expect(acmeMember('creator.cai@acme.test')->roleName())->toBe(Role::Planner)
            ->and(acmeMember('creator.cai@acme.test')->getRoleNames()->all())->toBe(['planner'])
            ->and(Gate::forUser($cai)->allows(Permission::WorkEdit))->toBeTrue();
    });
});

it('R6: refuses to change your own role', function () {
    inTenant('acme', function () {
        expect(fn () => changeRole('admin.ada@acme.test', 'admin.ada@acme.test', Role::Planner))
            ->toThrow(ActionRefused::class, ChangeMemberRole::OWN_ROLE);

        expect(acmeMember('admin.ada@acme.test')->roleName())->toBe(Role::TenantAdmin);
    });
});

it('R7: refuses to demote the last Tenant Admin', function () {
    inTenant('acme', function () {
        expect(fn () => changeRole('super.sam@briefish.test', 'admin.ada@acme.test', Role::Planner))
            ->toThrow(ActionRefused::class, TenantAdmins::LAST_ADMIN);

        expect(acmeMember('admin.ada@acme.test')->roleName())->toBe(Role::TenantAdmin);
    });
});

it('R7: allows demoting a Tenant Admin while another one remains, even one still invited', function (string $otherAdmin) {
    inTenant('acme', function () use ($otherAdmin) {
        changeRole('admin.ada@acme.test', $otherAdmin, Role::TenantAdmin);
        changeRole($otherAdmin, 'admin.ada@acme.test', Role::Planner);

        expect(acmeMember('admin.ada@acme.test')->roleName())->toBe(Role::Planner);
    });
})->with(['planner.pia@acme.test', 'invited.ivy@acme.test']);

it('R7: does not count a removed member as the remaining Tenant Admin', function () {
    inTenant('acme', function () {
        changeRole('admin.ada@acme.test', 'planner.pia@acme.test', Role::TenantAdmin);
        Member::query()->whereKey(account('planner.pia@acme.test')->id)->update(['status' => MemberStatus::Removed]);

        expect(fn () => changeRole('super.sam@briefish.test', 'admin.ada@acme.test', Role::Planner))
            ->toThrow(ActionRefused::class, TenantAdmins::LAST_ADMIN);
    });
});

it('P4: clears the freelancer flag when a Creator gets another role', function () {
    inTenant('acme', function () {
        changeRole('admin.ada@acme.test', 'freelancer.fay@acme.test', Role::Planner);

        expect(acmeMember('freelancer.fay@acme.test')->is_freelancer)->toBeFalse();
    });
});

it('R8: leaves the old role and freelancer flag when the change fails part-way', function () {
    inTenant('acme', function () {
        Member::saving(fn () => throw new RuntimeException('Saving failed.'));

        expect(fn () => changeRole('admin.ada@acme.test', 'freelancer.fay@acme.test', Role::Planner))
            ->toThrow(RuntimeException::class, 'Saving failed.');

        $fay = acmeMember('freelancer.fay@acme.test');

        expect($fay->roleName())->toBe(Role::Creator)
            ->and($fay->is_freelancer)->toBeTrue();
    });
});
