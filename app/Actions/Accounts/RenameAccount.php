<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Jobs\CopyAccountName;
use App\Models\Membership;
use App\Models\User;

/**
 * Spec X5. The name belongs to the account and every tenant the person is in shows a
 * copy. A Superuser's hidden member rows are refreshed when they next enter instead.
 */
final class RenameAccount
{
    public function handle(User $user, string $name): void
    {
        if ($user->name === $name) {
            return;
        }

        $user->name = $name;
        $user->save();

        $this->copyToTenants($user);
    }

    /**
     * Switches tenant for each dispatch, so it must not run inside a transaction on the
     * tenant connection.
     */
    public function copyToTenants(User $user): void
    {
        $user->memberships()->whereHas('tenant')->with('tenant')->get()->each(function (Membership $membership) use ($user): void {
            $membership->tenant->execute(function () use ($user): void {
                CopyAccountName::dispatch($user->id);
            });
        });
    }
}
