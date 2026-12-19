<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\SwitchTenantTask;

/**
 * Gives each tenant its own cache key prefix, which also separates rate-limiter
 * counters, since the limiter uses the same store. Requires a store that can change
 * its prefix in place: a store rebuilt on every switch would also leave the rate
 * limiter holding the old one.
 */
final class TenantCache implements SwitchTenantTask
{
    private string $landlordPrefix;

    public function __construct()
    {
        $this->landlordPrefix = config()->string('cache.prefix');
    }

    public static function prefix(Tenant $tenant): string
    {
        return "tenant-{$tenant->id}-";
    }

    public function makeCurrent(IsTenant $tenant): void
    {
        // Read now, not at boot: the prefix can change after boot (parallel tests add a
        // token to it), and Spatie forgets the previous tenant first, so this is the landlord's.
        $this->landlordPrefix = Cache::store()->getStore()->getPrefix();

        /** @var Tenant $tenant */
        $this->usePrefix(self::prefix($tenant));
    }

    public function forgetCurrent(): void
    {
        $this->usePrefix($this->landlordPrefix);
    }

    public static function forget(Tenant $tenant): void
    {
        $store = Cache::store()->getStore();

        if (! $store instanceof DatabaseStore) {
            throw new LogicException('Clearing one tenant\'s cache entries is only supported on the database cache store.');
        }

        $prefix = self::prefix($tenant).'%';
        $store->getConnection()->table(config()->string('cache.stores.database.table'))->where('key', 'like', $prefix)->delete();
        $store->getConnection()->table('cache_locks')->where('key', 'like', $prefix)->delete();
    }

    private function usePrefix(string $prefix): void
    {
        config()->set('cache.prefix', $prefix);

        $store = Cache::store()->getStore();

        if (! method_exists($store, 'setPrefix')) {
            throw new LogicException('The '.config()->string('cache.default').' cache store can\'t change its prefix, so tenants would share its entries.');
        }

        $store->setPrefix($prefix);
    }
}
