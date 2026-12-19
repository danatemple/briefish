<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;

/**
 * An account. Lives in the landlord database; inside a tenant the same person is a Member.
 *
 * @property string $id
 * @property string $email
 * @property string $name
 * @property string|null $password
 * @property bool $is_superuser
 * @property bool $email_digest
 * @property string|null $last_tenant_id
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable|null $closed_at
 * @property string|null $closed_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, UsesLandlordConnection;

    protected $attributes = [
        'is_superuser' => false,
        'email_digest' => true,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_superuser' => 'boolean',
            'email_digest' => 'boolean',
            'last_login_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => self::normaliseEmail($value));
    }

    public static function normaliseEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<UserIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    /** There is no "remember me", so there is no remember token. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** @return HasMany<LoginEvent, $this> */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(LoginEvent::class);
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }
}
