<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MembershipStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;

/**
 * Says that a user may enter a tenant. Their role and details in that tenant are on their Member row there.
 *
 * @property string $id
 * @property string $user_id
 * @property string $tenant_id
 * @property MembershipStatus $status
 * @property string|null $invited_by
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $last_entered_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Tenant $tenant
 */
class Membership extends Model
{
    use HasUuids;
    use UsesLandlordConnection;

    protected $fillable = ['user_id', 'tenant_id', 'status', 'invited_by', 'accepted_at'];

    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'accepted_at' => 'immutable_datetime',
            'last_entered_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
