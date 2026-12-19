<?php

declare(strict_types=1);

use App\Actions\People\RemovePerson;
use App\Actions\People\TenantAdmins;
use App\Enums\MemberStatus;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

function removeFromAcme(string $email, string $actor = 'admin.ada@acme.test'): TestResponse
{
    return test()->actingAs(account($actor))->delete(tenantUrl('acme', '/people/'.account($email)->id));
}

it('P7: removes a person, keeping their member row with their name', function () {
    $cai = account('creator.cai@acme.test');

    removeFromAcme('creator.cai@acme.test')->assertSessionHasNoErrors()->assertRedirect(tenantUrl('acme', '/people'));

    inTenant('acme', function () use ($cai) {
        $member = Member::query()->findOrFail($cai->id);

        expect($member->status)->toBe(MemberStatus::Removed)
            ->and($member->removed_at)->not->toBeNull()
            ->and($member->name)->toBe('Creator Cai')
            ->and($member->getRoleNames()->all())->toBe([])
            ->and(DB::connection('tenant')->table('brand_member')->where('member_id', $cai->id)->exists())->toBeFalse();
    });

    expect($cai->memberships()->exists())->toBeFalse();
});

it('P7: closes the account of someone left with no tenant, naming who closed it', function () {
    $cai = account('creator.cai@acme.test');

    removeFromAcme('creator.cai@acme.test');

    $cai->refresh();
    expect($cai->isClosed())->toBeTrue()
        ->and($cai->closed_by)->toBe(account('admin.ada@acme.test')->id);
});

it('P7: keeps the account of someone still in another tenant', function () {
    $max = account('multi.max@briefish.test');
    $max->forceFill(['last_tenant_id' => tenant('acme')->id])->save();

    removeFromAcme('multi.max@briefish.test');

    $max->refresh();
    expect($max->isClosed())->toBeFalse()
        ->and($max->last_tenant_id)->toBeNull()
        ->and($max->memberships()->pluck('tenant_id')->all())->toBe([tenant('zenith')->id]);
});

it('P7: refuses entry from the next request', function () {
    $browser = loggedInBrowser('multi.max@briefish.test');
    $browser->get(tenantUrl('acme'))->assertOk();

    removeFromAcme('multi.max@briefish.test');

    $browser->get(tenantUrl('acme'))->assertNotFound();
    $browser->get(tenantUrl('zenith'))->assertOk();
});

it('P7: refuses removing yourself', function () {
    removeFromAcme('admin.ada@acme.test')->assertSessionHasErrors(['action' => RemovePerson::SELF]);
});

it('R7: refuses removing the last Tenant Admin, and allows it when there is another', function () {
    removeFromAcme('admin.ada@acme.test', 'super.sam@briefish.test')->assertSessionHasErrors(['action' => TenantAdmins::LAST_ADMIN]);
    expect(inTenant('acme', fn () => memberFor('admin.ada@acme.test')->status))->toBe(MemberStatus::Active);

    inTenant('acme', fn () => memberFor('planner.pia@acme.test')->syncRoles('tenant_admin'));

    $adaId = account('admin.ada@acme.test')->id;

    removeFromAcme('admin.ada@acme.test', 'super.sam@briefish.test')->assertSessionHasNoErrors();
    expect(inTenant('acme', fn () => Member::query()->findOrFail($adaId)->status))->toBe(MemberStatus::Removed);
});

it('removes an invited person and their pending invitation', function () {
    $this->actingAs(account('admin.zed@zenith.test'))
        ->delete(tenantUrl('zenith', '/people/'.account('planner.pia@acme.test')->id))
        ->assertSessionHasNoErrors();

    expect(account('planner.pia@acme.test')->memberships()->pluck('tenant_id')->all())->toBe([tenant('acme')->id])
        ->and(account('planner.pia@acme.test')->isClosed())->toBeFalse();
});

it('needs people.manage to remove a person', function () {
    removeFromAcme('creator.cai@acme.test', 'planner.pia@acme.test')->assertForbidden();
});
