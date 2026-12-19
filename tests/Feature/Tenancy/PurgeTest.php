<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Models\ImpersonationToken;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantEmailDomain;
use App\Models\User;
use App\Tenancy\TenantCache;
use App\Tenancy\TenantDatabaseCreator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function purgeBeta(): void
{
    test()->artisan('tenant:purge', ['subdomain' => 'beta'])
        ->expectsQuestion('Type the subdomain again to purge it', 'beta')
        ->assertSuccessful();
}

beforeEach(function () {
    $this->artisan('tenant:create', ['subdomain' => 'beta', 'name' => 'Beta'])->assertSuccessful();
    $this->beta = tenant('beta');
});

it('T11: refuses to purge a tenant that is not deleted', function () {
    $this->artisan('tenant:purge', ['subdomain' => 'beta'])
        ->expectsQuestion('Type the subdomain again to purge it', 'beta')
        ->expectsOutputToContain('must be deleted')
        ->assertFailed();

    expect(app(TenantDatabaseCreator::class)->exists($this->beta->database))->toBeTrue();
});

it('T11: purges nothing unless the subdomain is typed again', function () {
    $this->beta->delete();

    $this->artisan('tenant:purge', ['subdomain' => 'beta'])
        ->expectsQuestion('Type the subdomain again to purge it', 'acme')
        ->assertFailed();

    expect(Tenant::withTrashed()->whereKey($this->beta->id)->exists())->toBeTrue()
        ->and(app(TenantDatabaseCreator::class)->exists($this->beta->database))->toBeTrue();
});

it('T11: removes the database, files, cache entries and landlord rows of a deleted tenant', function () {
    Storage::fake();
    Storage::put("tenants/{$this->beta->id}/brief.pdf", 'pdf');
    Storage::put('tenants/'.tenant('acme')->id.'/brief.pdf', 'pdf');
    $max = account('multi.max@briefish.test');
    Membership::query()->create(['user_id' => $max->id, 'tenant_id' => $this->beta->id, 'status' => MembershipStatus::Active]);
    $max->forceFill(['last_tenant_id' => $this->beta->id])->save();
    $this->beta->execute(fn () => Cache::forever('brands', 'beta brands'));
    inTenant('acme', fn () => Cache::forever('brands', 'acme brands'));
    $this->beta->delete();

    purgeBeta();

    expect(app(TenantDatabaseCreator::class)->exists($this->beta->database))->toBeFalse()
        ->and(Tenant::withTrashed()->whereKey($this->beta->id)->exists())->toBeFalse()
        ->and(Membership::query()->where('tenant_id', $this->beta->id)->exists())->toBeFalse()
        ->and($max->refresh()->last_tenant_id)->toBeNull();
    expect(DB::connection('landlord')->table('cache')->where('key', 'like', TenantCache::prefix($this->beta).'%')->exists())->toBeFalse()
        ->and(inTenant('acme', fn () => Cache::get('brands')))->toBe('acme brands');
    Storage::assertMissing("tenants/{$this->beta->id}/brief.pdf");
    Storage::assertExists('tenants/'.tenant('acme')->id.'/brief.pdf');
});

it('T11: deletes the tenant\'s email domains and impersonation tokens', function () {
    $this->beta->emailDomains()->create(['domain' => 'beta.test']);
    ImpersonationToken::query()->create([
        'token_hash' => hash('sha256', 'token'),
        'issued_by' => account('super.sam@briefish.test')->id,
        'target_user_id' => account('multi.max@briefish.test')->id,
        'tenant_id' => $this->beta->id,
        'expires_at' => now()->addMinutes(5),
    ]);
    $this->beta->delete();

    purgeBeta();

    expect(TenantEmailDomain::query()->where('domain', 'beta.test')->exists())->toBeFalse()
        ->and(ImpersonationToken::query()->exists())->toBeFalse();
});

it('T11: closes accounts left with no tenant, and keeps those with another', function () {
    $onlyBeta = User::factory()->create(['name' => 'Beta Only']);
    $max = account('multi.max@briefish.test');
    foreach ([$onlyBeta, $max] as $user) {
        Membership::query()->create(['user_id' => $user->id, 'tenant_id' => $this->beta->id, 'status' => MembershipStatus::Active]);
    }
    $this->beta->delete();

    purgeBeta();

    expect($onlyBeta->refresh()->isClosed())->toBeTrue()
        ->and($onlyBeta->name)->toBe('Beta Only')
        ->and($max->refresh()->isClosed())->toBeFalse()
        ->and(account('super.sam@briefish.test')->isClosed())->toBeFalse();
});
