<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\SwitchTenantTask;

/**
 * Points the `tenant` disk at `tenants/<tenant id>/` on the disk tenant files live on,
 * through the disk's own root, which local and S3 disks both support.
 * With no tenant current the disk refuses to be used, as the tenant database does.
 */
final class TenantFiles implements SwitchTenantTask
{
    public const string DISK = 'tenant';

    public const string NO_TENANT_DRIVER = 'no-tenant';

    public static function directory(Tenant $tenant): string
    {
        return "tenants/{$tenant->id}";
    }

    /** The disk that holds every tenant's directory. */
    public static function root(): Filesystem
    {
        return Storage::disk(config()->string('filesystems.tenant_files_disk'));
    }

    public function makeCurrent(IsTenant $tenant): void
    {
        /** @var Tenant $tenant */
        $disk = config()->array('filesystems.disks.'.config()->string('filesystems.tenant_files_disk'));
        $root = is_string($disk['root'] ?? null) && $disk['root'] !== '' ? rtrim($disk['root'], '/').'/' : '';

        $this->configure([...$disk, 'root' => $root.self::directory($tenant)]);
    }

    public function forgetCurrent(): void
    {
        $this->configure(['driver' => self::NO_TENANT_DRIVER]);
    }

    /** @param array<mixed> $disk */
    private function configure(array $disk): void
    {
        config()->set('filesystems.disks.'.self::DISK, $disk);
        Storage::forgetDisk(self::DISK);
    }
}
