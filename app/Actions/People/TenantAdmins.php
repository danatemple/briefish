<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Exceptions\ActionRefused;
use App\Models\Member;
use App\Models\TenantRole;
use LogicException;

/** Spec R7: a tenant always keeps a Tenant Admin who isn't removed. */
final class TenantAdmins
{
    public const string LAST_ADMIN = 'A workspace needs at least one Tenant Admin. Make someone else a Tenant Admin first.';

    /**
     * Must run inside a transaction on the tenant connection. Locking the role row makes
     * concurrent changes to Tenant Admins wait for each other, so two admins demoting each
     * other at once can't both succeed; the count is read after the lock is held.
     */
    public function refuseLosingLast(Member $member): void
    {
        if ($member->getConnection()->transactionLevel() === 0) {
            throw new LogicException('Checking for the last Tenant Admin needs a transaction.');
        }

        TenantRole::query()->where('name', Role::TenantAdmin->value)->lockForUpdate()->first();

        $others = Member::query()
            ->role(Role::TenantAdmin->value)
            ->whereKeyNot($member->id)
            ->where('kind', MemberKind::Person)
            ->where('status', '!=', MemberStatus::Removed)
            ->exists();

        if (! $others) {
            throw new ActionRefused(self::LAST_ADMIN);
        }
    }
}
