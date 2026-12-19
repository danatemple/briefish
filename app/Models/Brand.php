<?php

declare(strict_types=1);

namespace App\Models;

use App\Brands\BrandVisibilityScope;
use Carbon\CarbonImmutable;
use Database\Factories\BrandFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * Brands are archived, never deleted. Queries return only the brands the logged-in
 * member can see (BrandVisibilityScope).
 *
 * @property string $id
 * @property string $name
 * @property string $colour
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Brand extends Model
{
    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    use HasUuids;
    use UsesTenantConnection;

    protected $fillable = ['name', 'colour'];

    protected static function booted(): void
    {
        static::addGlobalScope(new BrandVisibilityScope('id'));
    }

    protected function casts(): array
    {
        return [
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** @return BelongsToMany<Member, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Member::class)->withPivot('granted_by', 'created_at');
    }

    /**
     * Ignores case, and ignores visibility so a hidden brand still blocks its name.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNamed(Builder $query, string $name): void
    {
        $query->withoutGlobalScope(BrandVisibilityScope::class)->whereRaw('lower(name) = lower(?)', [$name]);
    }
}
