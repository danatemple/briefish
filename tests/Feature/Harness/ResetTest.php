<?php

declare(strict_types=1);

use App\Models\Tenant;
use Tests\Fixtures\Models\TestWidget;

it('lets a test write to the landlord and to both tenants', function () {
    Tenant::query()->where('subdomain', 'acme')->update(['name' => 'Renamed']);
    inTenant('acme', fn () => TestWidget::query()->create(['name' => 'left behind']));
    inTenant('zenith', fn () => TestWidget::query()->create(['name' => 'left behind']));

    expect(tenant('acme')->name)->toBe('Renamed');
});

it('undoes those writes before the next test runs', function () {
    expect(tenant('acme')->name)->toBe('Acme')
        ->and(inTenant('acme', fn () => TestWidget::query()->count()))->toBe(0)
        ->and(inTenant('zenith', fn () => TestWidget::query()->count()))->toBe(0);
});
