<?php

declare(strict_types=1);

namespace App\Brands;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Limits every query to the brands the logged-in member can see (spec B3), so lists,
 * search and route-model binding all leave the rest out, and an unseen item is simply
 * not found (B4). With nobody logged in (queued jobs, console commands) nothing is
 * filtered: that code acts for the system, not for a person.
 *
 * @implements Scope<Model>
 */
final readonly class BrandVisibilityScope implements Scope
{
    public function __construct(private string $brandIdColumn) {}

    /** @param Builder<covariant Model> $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            app(BrandAccess::class)->limit($builder, $user, $model->qualifyColumn($this->brandIdColumn));
        }
    }
}
