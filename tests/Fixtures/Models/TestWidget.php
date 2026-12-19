<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * A tenant-database model that exists only in tests, for proving tenancy mechanics
 * before the real tenant models exist.
 *
 * @property string $id
 * @property string $name
 */
class TestWidget extends Model
{
    use HasUuids;
    use UsesTenantConnection;

    protected $fillable = ['name'];
}
