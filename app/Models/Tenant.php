<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TenantStatus;
use App\Tenancy\NoCurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Multitenancy\Models\Tenant as SpatieTenant;

/**
 * @property string $id
 * @property string $name
 * @property string $subdomain
 * @property string $database
 * @property TenantStatus $status
 * @property bool $is_template
 * @property bool $is_demo
 * @property string|null $provisioning_error
 * @property CarbonImmutable|null $provisioned_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Tenant extends SpatieTenant
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'subdomain',
        'database',
        'status',
        'is_template',
        'is_demo',
    ];

    protected $attributes = [
        'status' => 'provisioning',
        'is_template' => false,
        'is_demo' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'is_template' => 'boolean',
            'is_demo' => 'boolean',
            'provisioned_at' => 'immutable_datetime',
        ];
    }

    public static function currentOrFail(): self
    {
        $tenant = self::current();

        if (! $tenant instanceof self) {
            throw new NoCurrentTenant('This needs a current tenant.');
        }

        return $tenant;
    }

    /**
     * @template TResult
     *
     * @param  callable(static): TResult  $callable
     * @return TResult
     */
    public function execute(callable $callable): mixed
    {
        return parent::execute($callable);
    }

    public function getDatabaseName(): string
    {
        return $this->database;
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<TenantEmailDomain, $this> */
    public function emailDomains(): HasMany
    {
        return $this->hasMany(TenantEmailDomain::class);
    }
}
