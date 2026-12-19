<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * Stands in for Projects and Tasks until they exist, to prove brand scoping.
 *
 * @property string $id
 * @property string $brand_id
 * @property string $name
 */
class TestBrandItem extends Model
{
    use BelongsToBrand;
    use HasUuids;
    use UsesTenantConnection;

    protected $fillable = ['brand_id', 'name'];
}
