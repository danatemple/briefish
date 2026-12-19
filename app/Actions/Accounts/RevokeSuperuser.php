<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Exceptions\ActionRefused;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RevokeSuperuser
{
    public function handle(User $user): void
    {
        if (! $user->is_superuser) {
            throw new ActionRefused("{$user->email} is not a Superuser.");
        }

        DB::connection('landlord')->transaction(function () use ($user): void {
            // Postgres can't lock rows under an aggregate, so the rows are fetched and counted here.
            $superuserIds = User::query()->where('is_superuser', true)->lockForUpdate()->pluck('id');

            if ($superuserIds->count() <= 1) {
                throw new ActionRefused('The platform must keep at least one Superuser.');
            }

            $user->is_superuser = false;
            $user->save();
        });
    }
}
