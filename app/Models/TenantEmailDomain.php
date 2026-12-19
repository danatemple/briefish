<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;

/**
 * A domain whose addresses may sign up to the tenant by themselves (spec SU1). In the
 * landlord database because login, on the apex domain, needs it before any tenant is current.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $domain
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Tenant $tenant
 */
class TenantEmailDomain extends Model
{
    use HasUuids;
    use UsesLandlordConnection;

    protected $fillable = ['tenant_id', 'domain', 'created_by'];

    public static function normalise(string $domain): string
    {
        return Str::lower(trim($domain));
    }

    /** @return Attribute<string, string> */
    protected function domain(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => self::normalise($value));
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
