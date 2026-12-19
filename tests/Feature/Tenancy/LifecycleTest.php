<?php

declare(strict_types=1);

use App\Enums\TenantStatus;
use App\Models\Tenant;

it('T8: renames a tenant without touching its subdomain or database', function () {
    $this->artisan('tenant:rename', ['subdomain' => 'acme', 'name' => 'Acme Group'])->assertSuccessful();

    expect(tenant('acme'))
        ->name->toBe('Acme Group')
        ->subdomain->toBe('acme')
        ->database->toEndWith('tenant_acme');
});

it('T9: deactivates an active tenant and reactivates it', function () {
    $this->artisan('tenant:deactivate', ['subdomain' => 'acme'])->assertSuccessful();
    expect(tenant('acme')->status)->toBe(TenantStatus::Deactivated);

    $this->artisan('tenant:reactivate', ['subdomain' => 'acme'])->assertSuccessful();
    expect(tenant('acme')->status)->toBe(TenantStatus::Active);
});

it('T9: refuses to deactivate a tenant that is not active, or reactivate one that is', function () {
    tenant('zenith')->update(['status' => TenantStatus::Failed]);

    $this->artisan('tenant:deactivate', ['subdomain' => 'zenith'])->assertFailed();
    $this->artisan('tenant:reactivate', ['subdomain' => 'acme'])->assertFailed();

    expect(tenant('zenith')->status)->toBe(TenantStatus::Failed)
        ->and(tenant('acme')->status)->toBe(TenantStatus::Active);
});

it('T10: deletes a tenant and restores it with the status it had', function () {
    $this->artisan('tenant:deactivate', ['subdomain' => 'acme'])->assertSuccessful();
    $this->artisan('tenant:delete', ['subdomain' => 'acme'])->assertSuccessful();

    expect(Tenant::query()->where('subdomain', 'acme')->exists())->toBeFalse();

    $this->artisan('tenant:restore', ['subdomain' => 'acme'])->assertSuccessful();

    expect(tenant('acme')->status)->toBe(TenantStatus::Deactivated);
});

it('T10: treats a deleted tenant as missing for every change except restore and purge', function () {
    tenant('acme')->delete();

    $this->artisan('tenant:deactivate', ['subdomain' => 'acme'])
        ->expectsOutputToContain('No tenant has that subdomain')
        ->assertFailed();
});

it('T10: refuses to restore a tenant that is not deleted', function () {
    $this->artisan('tenant:restore', ['subdomain' => 'acme'])
        ->expectsOutputToContain("isn't deleted")
        ->assertFailed();
});
