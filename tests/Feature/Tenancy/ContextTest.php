<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Tenancy\NoCurrentTenant;
use App\Tenancy\TenantChannel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Exceptions\CurrentTenantCouldNotBeDeterminedInTenantAwareJob;
use Tests\Fixtures\Jobs\RecordTenant;
use Tests\Fixtures\Jobs\RecordTenantAsLandlord;

beforeEach(function () {
    RecordTenant::$seen = [];
});

it('C4: gives each tenant its own cache entries', function () {
    Cache::put('greeting', 'landlord');
    inTenant('acme', fn () => Cache::put('greeting', 'acme'));

    expect(inTenant('zenith', fn () => Cache::get('greeting')))->toBeNull()
        ->and(inTenant('acme', fn () => Cache::get('greeting')))->toBe('acme')
        ->and(Cache::get('greeting'))->toBe('landlord');
});

it('C4: gives each tenant its own rate-limiter counters', function () {
    inTenant('acme', fn () => RateLimiter::hit('invite:someone'));

    expect(inTenant('zenith', fn () => RateLimiter::attempts('invite:someone')))->toBe(0)
        ->and(RateLimiter::attempts('invite:someone'))->toBe(0)
        ->and(inTenant('acme', fn () => RateLimiter::attempts('invite:someone')))->toBe(1);
});

it('C4: keeps each tenant\'s files under tenants/<tenant id>/', function () {
    $root = storage_path('framework/testing/tenant-files');
    config(['filesystems.disks.local.root' => $root]);

    try {
        inTenant('acme', fn () => Storage::disk('tenant')->put('brief.txt', 'acme brief'));

        expect(File::get($root.'/tenants/'.tenant('acme')->id.'/brief.txt'))->toBe('acme brief')
            ->and(inTenant('zenith', fn () => Storage::disk('tenant')->exists('brief.txt')))->toBeFalse()
            ->and(inTenant('acme', fn () => Storage::disk('tenant')->get('brief.txt')))->toBe('acme brief');
    } finally {
        File::deleteDirectory($root);
    }
});

it('C4: refuses the tenant disk when no tenant is current', function () {
    inTenant('acme', fn () => Storage::disk('tenant')->exists('anything'));

    Storage::disk('tenant');
})->throws(NoCurrentTenant::class);

it('C4: names broadcast channels after the current tenant', function () {
    expect(inTenant('acme', fn () => TenantChannel::name('bell')))->toBe('tenant.'.tenant('acme')->id.'.bell');

    TenantChannel::name('bell');
})->throws(NoCurrentTenant::class);

it('C5: runs a job in the tenant it was dispatched from', function () {
    inTenant('acme', function () {
        RecordTenant::dispatch();
    });

    expect(RecordTenant::$seen)->toBe(['acme']);
});

it('C5: fails a tenant-aware job dispatched with no tenant current, without running it', function () {
    expect(function () {
        RecordTenant::dispatch();
    })->toThrow(CurrentTenantCouldNotBeDeterminedInTenantAwareJob::class)
        ->and(RecordTenant::$seen)->toBe([]);
});

it('C5: runs a landlord job with no tenant, even when dispatched from a tenant', function () {
    inTenant('acme', function () {
        RecordTenantAsLandlord::dispatch();

        expect(Tenant::current()?->subdomain)->toBe('acme');
    });

    expect(RecordTenant::$seen)->toBe([null]);
});

it('C6: a queue worker switches tenant per job and forgets it for landlord jobs', function () {
    inTenant('acme', function () {
        RecordTenant::dispatch()->onConnection('database');
    });
    inTenant('zenith', function () {
        RecordTenant::dispatch()->onConnection('database');
        RecordTenantAsLandlord::dispatch()->onConnection('database');
    });

    $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();

    expect(RecordTenant::$seen)->toBe(['acme', 'zenith', null])
        ->and(Tenant::current())->toBeNull();
});

it('C7: a loop over tenants leaves no tenant current, even when it throws', function () {
    Tenant::query()->get()->eachCurrent(fn () => null);
    expect(Tenant::current())->toBeNull();

    expect(fn () => Tenant::query()->get()->eachCurrent(fn (Tenant $tenant) => throw new RuntimeException($tenant->subdomain)))
        ->toThrow(RuntimeException::class)
        ->and(Tenant::current())->toBeNull();
});
