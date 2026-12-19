<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuthCodePurpose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;

/**
 * An emailed one-time code. Only its hash is stored.
 *
 * @property string $id
 * @property string $email
 * @property AuthCodePurpose $purpose
 * @property string $code_hash
 * @property CarbonImmutable $expires_at
 * @property int $attempts
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable $created_at
 */
class AuthCode extends Model
{
    use HasUuids;
    use UsesLandlordConnection;

    public const null UPDATED_AT = null;

    protected $fillable = ['email', 'purpose', 'code_hash', 'expires_at', 'attempts', 'consumed_at'];

    protected function casts(): array
    {
        return [
            'purpose' => AuthCodePurpose::class,
            'expires_at' => 'immutable_datetime',
            'attempts' => 'integer',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
