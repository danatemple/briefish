<?php

declare(strict_types=1);

use App\Tenancy\NoCurrentTenant;
use App\Tenancy\TenantDatabaseName;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\TestWidget;
use Tests\Support\TestDatabases;

it('C3: refuses a tenant model query when no tenant is current', function () {
    TestWidget::query()->count();
})->throws(NoCurrentTenant::class);

it('C3: refuses a raw query on the tenant connection when no tenant is current', function () {
    DB::connection('tenant')->select('select 1');
})->throws(NoCurrentTenant::class);

it('C3: refuses again once the tenant has been forgotten', function () {
    inTenant('acme', fn () => TestWidget::query()->count());

    TestWidget::query()->count();
})->throws(NoCurrentTenant::class);

it('C4: points the tenant connection at the current tenant database', function () {
    inTenant('acme', fn () => expect(DB::connection('tenant')->getDatabaseName())
        ->toBe(TestDatabases::tenantDatabase('acme')));

    inTenant('zenith', fn () => expect(DB::connection('tenant')->getDatabaseName())
        ->toBe(TestDatabases::tenantDatabase('zenith')));
});

it('C4: keeps rows written in one tenant out of the other', function () {
    inTenant('acme', fn () => TestWidget::query()->create(['name' => 'acme widget']));

    expect(inTenant('zenith', fn () => TestWidget::query()->count()))->toBe(0)
        ->and(inTenant('acme', fn () => TestWidget::query()->pluck('name')->all()))->toBe(['acme widget']);
});

it('T2: builds tenant database names from the configured prefix', function () {
    config(['tenancy.database_prefix' => 'lane3_']);
    expect(TenantDatabaseName::for('acme'))->toBe('lane3_tenant_acme');

    config(['tenancy.database_prefix' => '']);
    expect(TenantDatabaseName::for('acme'))->toBe('tenant_acme')
        ->and(TenantDatabaseName::for('my-agency'))->toBe('tenant_my-agency');
});
