<?php

declare(strict_types=1);

namespace App\Models;

use App\Auth\SyncRolesAndPermissions;
use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Enums\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;
use Spatie\Permission\Traits\HasRoles;

/**
 * A person inside one tenant. The id is the account's (User) id, which lives in the landlord database.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property MemberStatus $status
 * @property MemberKind $kind
 * @property bool $is_freelancer
 * @property string|null $capacity_hours
 * @property CarbonImmutable|null $start_on
 * @property CarbonImmutable|null $joined_at
 * @property CarbonImmutable|null $removed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Member extends Model
{
    use HasRoles;
    use UsesTenantConnection;

    protected string $guard_name = SyncRolesAndPermissions::GUARD;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'email',
        'status',
        'kind',
        'is_freelancer',
        'capacity_hours',
        'start_on',
        'joined_at',
        'removed_at',
    ];

    protected $attributes = [
        'kind' => 'person',
        'is_freelancer' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => MemberStatus::class,
            'kind' => MemberKind::class,
            'is_freelancer' => 'boolean',
            'capacity_hours' => 'decimal:2',
            'start_on' => 'immutable_date',
            'joined_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }

    /**
     * People routes only reach members who are listed (P1): not removed, not a Superuser's
     * hidden row. Anything else, including a malformed id, is not found.
     *
     * @param  Builder<self>|Relation<self, Model, mixed>  $query
     * @return Builder<self>|Relation<self, Model, mixed>
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): Builder|Relation
    {
        return parent::resolveRouteBindingQuery($query, Str::isUuid($value) ? $value : null, $field)
            ->where('kind', MemberKind::Person)
            ->where('status', '!=', MemberStatus::Removed);
    }

    /** @return BelongsToMany<Brand, $this> */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class)->withPivot('granted_by', 'created_at');
    }

    public function roleName(): ?Role
    {
        $name = $this->getRoleNames()->first();

        return is_string($name) ? Role::tryFrom($name) : null;
    }
}
