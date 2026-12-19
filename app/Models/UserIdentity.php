<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;

/**
 * An external identity (an SSO login) linked to an account. Matched on the provider's fixed ids, never on email.
 *
 * @property string $id
 * @property string $user_id
 * @property string $provider
 * @property string $provider_tenant
 * @property string $provider_subject
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class UserIdentity extends Model
{
    use HasUuids;
    use UsesLandlordConnection;

    protected $fillable = ['user_id', 'provider', 'provider_tenant', 'provider_subject'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
