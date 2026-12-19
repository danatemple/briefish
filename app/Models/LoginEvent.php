<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LoginMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;

/**
 * @property string $id
 * @property string $user_id
 * @property LoginMethod $method
 * @property string|null $ip
 * @property string|null $user_agent
 * @property CarbonImmutable $created_at
 */
class LoginEvent extends Model
{
    use HasUuids;
    use UsesLandlordConnection;

    public const null UPDATED_AT = null;

    protected $fillable = ['user_id', 'method', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['method' => LoginMethod::class];
    }
}
