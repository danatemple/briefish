<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;
use Spatie\Permission\Models\Permission;

class TenantPermission extends Permission
{
    use UsesTenantConnection;
}
