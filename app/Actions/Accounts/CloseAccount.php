<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the name, which tenants still show on the person's history, and scrubs the
 * address so it can be used for a new account.
 */
final class CloseAccount
{
    public function handle(User $user, ?User $closedBy = null): void
    {
        if ($user->isClosed()) {
            return;
        }

        DB::connection('landlord')->transaction(function () use ($user, $closedBy): void {
            $user->email = "closed-{$user->id}@closed.invalid";
            $user->password = null;
            $user->closed_at = now();
            $user->closed_by = $closedBy?->id;
            $user->save();

            DB::connection('landlord')->table('sessions')->where('user_id', $user->id)->delete();
        });
    }
}
