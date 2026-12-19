<?php

declare(strict_types=1);

namespace App\Auth;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\TenantPermission;
use App\Models\TenantRole;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Makes the current tenant's roles and permissions match App\Enums\Role. Permissions no
 * longer in the enum are deleted, with their grants. Roles are never deleted, because
 * that would leave members without one.
 */
final class SyncRolesAndPermissions
{
    public const string GUARD = 'web';

    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function sync(): void
    {
        DB::connection('tenant')->transaction(function (): void {
            $names = array_map(fn (Permission $permission): string => $permission->value, Permission::cases());

            foreach ($names as $name) {
                TenantPermission::query()->firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
            }

            TenantPermission::query()->whereNotIn('name', $names)->delete();

            foreach (Role::cases() as $role) {
                $record = TenantRole::query()->firstOrCreate(['name' => $role->value, 'guard_name' => self::GUARD]);
                $record->permissions()->sync(
                    TenantPermission::query()
                        ->where('guard_name', self::GUARD)
                        ->whereIn('name', array_map(fn (Permission $permission): string => $permission->value, $role->permissions()))
                        ->pluck('id')
                        ->all(),
                );
            }
        });

        $this->registrar->forgetCachedPermissions();
    }
}
