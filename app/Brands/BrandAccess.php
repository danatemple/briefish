<?php

declare(strict_types=1);

namespace App\Brands;

use App\Auth\MemberPermissions;
use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Enums\Permission;
use App\Models\Brand;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Spec B2: who sees which brand. Needs a tenant to be current. */
final readonly class BrandAccess
{
    public function __construct(private MemberPermissions $permissions) {}

    public function seesAll(User $user): bool
    {
        return $this->permissions->has($user, Permission::BrandsSeeAll);
    }

    /**
     * Limits a query on brands, or on a brand-owned model, to what the given user can see,
     * in place of the logged-in member's view that BrandVisibilityScope applies.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function visibleTo(Builder $query, User $user): Builder
    {
        $model = $query->getModel();
        $query->withoutGlobalScope(BrandVisibilityScope::class);
        $this->limit($query, $user, $model->qualifyColumn($model instanceof Brand ? 'id' : 'brand_id'));

        return $query;
    }

    /** @param Builder<covariant Model> $query */
    public function limit(Builder $query, User $user, string $brandIdColumn): void
    {
        if (! $this->seesAll($user)) {
            $query->whereIn($brandIdColumn, $this->grantedBrandIds($user));
        }
    }

    /** Spec B5: a brand an item may be created in or moved to. */
    public function canAssign(User $user, mixed $brandId): bool
    {
        return is_string($brandId)
            && Str::isUuid($brandId)
            && $this->visibleTo(Brand::query(), $user)->whereKey($brandId)->whereNull('archived_at')->exists();
    }

    /**
     * Spec B6: the brands offered to someone in pickers and filters.
     *
     * @return Builder<Brand>
     */
    public function offeredTo(User $user): Builder
    {
        return $this->visibleTo(Brand::query(), $user)->whereNull('archived_at')->orderBy('name');
    }

    /**
     * Spec P9: members a person picker may offer for an item in this brand. Superusers
     * aren't offered: they are never assigned.
     *
     * @return Builder<Member>
     */
    public function membersWhoCanSee(Brand $brand): Builder
    {
        return Member::query()
            ->where('kind', MemberKind::Person)
            ->where('status', '!=', MemberStatus::Removed)
            ->where(fn (Builder $query) => $query
                ->whereExists(fn (QueryBuilder $grant) => $grant
                    ->from('brand_member')
                    ->whereColumn('brand_member.member_id', 'members.id')
                    ->where('brand_member.brand_id', $brand->id))
                ->orWhereHas('roles.permissions', fn (Builder $permission) => $permission->where('name', Permission::BrandsSeeAll->value)));
    }

    private function grantedBrandIds(User $user): QueryBuilder
    {
        return DB::connection('tenant')->table('brand_member')
            ->select('brand_member.brand_id')
            ->join('members', 'members.id', '=', 'brand_member.member_id')
            ->where('brand_member.member_id', $user->id)
            ->where('members.kind', MemberKind::Person->value)
            ->where('members.status', '!=', MemberStatus::Removed->value);
    }
}
