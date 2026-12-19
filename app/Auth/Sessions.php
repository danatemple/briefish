<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A user's sessions, which are database rows. Ending one deletes its row, so the
 * browser holding it is logged out on its next request.
 */
final class Sessions
{
    public function endAllFor(User $user): void
    {
        $this->of($user)->delete();
    }

    public function endOthersFor(User $user, string $currentSessionId): void
    {
        $this->of($user)->where('id', '!=', $currentSessionId)->delete();
    }

    private function of(User $user): Builder
    {
        return DB::connection('landlord')->table(config()->string('session.table'))->where('user_id', $user->id);
    }
}
