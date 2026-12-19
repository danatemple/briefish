<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;

it('E5: sends someone with one tenant and no invitations straight into it', function () {
    $this->actingAs(account('admin.ada@acme.test'))
        ->get('/tenants')
        ->assertRedirect(tenantUrl('acme'));
});

it('E5: lists every tenant a member of several may enter, marking the last used', function () {
    $max = account('multi.max@briefish.test');
    $max->forceFill(['last_tenant_id' => tenant('zenith')->id])->save();

    $this->actingAs($max)->get('/tenants')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('tenants/index')
        ->has('tenants', 2)
        ->where('tenants.0.name', 'Acme')
        ->where('tenants.0.url', tenantUrl('acme'))
        ->where('tenants.0.isLastUsed', false)
        ->where('tenants.1.name', 'Zenith')
        ->where('tenants.1.isLastUsed', true)
        ->has('invitations', 0));
});

it('E5: shows pending invitations separately, so one tenant plus an invitation still gets the picker', function () {
    $this->actingAs(account('planner.pia@acme.test'))->get('/tenants')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('tenants/index')
        ->has('tenants', 1)
        ->where('tenants.0.name', 'Acme')
        ->has('invitations', 1)
        ->where('invitations.0.tenantName', 'Zenith'));
});

it('E5: always gives a Superuser the picker, with the template and deactivated tenants', function () {
    $this->artisan('tenant:deactivate', ['subdomain' => 'zenith'])->assertSuccessful();

    $this->actingAs(account('super.sam@briefish.test'))->get('/tenants')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('tenants/index')
        ->has('tenants', 3)
        ->where('tenants.0.name', 'Template')
        ->where('tenants.0.isTemplate', true)
        ->where('tenants.2.name', 'Zenith')
        ->where('tenants.2.status', 'deactivated'));
});

it('E5: lists nothing for an account whose only tenant is deactivated', function () {
    $this->artisan('tenant:deactivate', ['subdomain' => 'zenith'])->assertSuccessful();

    $this->actingAs(account('admin.zed@zenith.test'))->get('/tenants')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('tenants', 0));
});
