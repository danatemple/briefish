<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Brands\BrandVisibilityScope;
use App\Models\Brand;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For models owned by a brand (spec B3). The model needs a required `brand_id`.
 * Queries only return rows in brands the logged-in member can see; see
 * BrandVisibilityScope for when that doesn't apply, and BrandAccess::visibleTo() to
 * check for someone other than the logged-in member.
 *
 * @property string $brand_id
 * @property-read Brand $brand
 */
trait BelongsToBrand
{
    public static function bootBelongsToBrand(): void
    {
        static::addGlobalScope(new BrandVisibilityScope('brand_id'));
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
