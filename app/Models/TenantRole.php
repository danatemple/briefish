<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;
use Spatie\Permission\Models\Role;

class TenantRole extends Role
{
    use UsesTenantConnection;
}
