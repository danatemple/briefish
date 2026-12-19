<?php

declare(strict_types=1);

use App\Models\Tenant;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['tenancy.migration_paths' => [...config()->array('tenancy.migration_paths'), 'tests/Fixtures/migrations/tenant-extra']]);
});

it('T12: reports the migrations each tenant has still to run', function () {
    $this->artisan('tenants:status')
        ->expectsTable(['Tenant', 'Pending migrations'], [
            ['template', '2026_01_02_000000_create_test_extras_table'],
            ['acme', '2026_01_02_000000_create_test_extras_table'],
            ['zenith', '2026_01_02_000000_create_test_extras_table'],
        ])
        ->assertSuccessful();

    $this->artisan('tenants:migrate')->assertSuccessful();

    $this->artisan('tenants:status')
        ->expectsTable(['Tenant', 'Pending migrations'], [
            ['template', 'up to date'],
            ['acme', 'up to date'],
            ['zenith', 'up to date'],
        ])
        ->assertSuccessful();
});

it('T12: migrates deleted and deactivated tenants too, so a restored one is up to date', function () {
    $this->artisan('tenant:deactivate', ['subdomain' => 'acme'])->assertSuccessful();
    tenant('zenith')->delete();

    $this->artisan('tenants:migrate')->assertSuccessful();

    expect(inTenant('acme', fn (): bool => Schema::connection('tenant')->hasTable('test_extras')))->toBeTrue()
        ->and(Tenant::withTrashed()->where('subdomain', 'zenith')->sole()
            ->execute(fn (): bool => Schema::connection('tenant')->hasTable('test_extras')))->toBeTrue();
});

it('T12, C7: stops at the first tenant that fails, naming it, and leaves no tenant current', function () {
    inTenant('acme', fn () => Schema::connection('tenant')->create('test_extras', fn ($table) => $table->uuid('id')));

    $this->artisan('tenants:migrate')
        ->expectsOutputToContain('Migrating acme failed')
        ->assertFailed();

    expect(inTenant('template', fn (): bool => Schema::connection('tenant')->hasTable('test_extras')))->toBeTrue()
        ->and(inTenant('zenith', fn (): bool => Schema::connection('tenant')->hasTable('test_extras')))->toBeFalse()
        ->and(Tenant::current())->toBeNull();
});
