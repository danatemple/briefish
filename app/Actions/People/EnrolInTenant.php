<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Spec I6: joining a tenant writes to two databases. The landlord rows go first; the
 * tenant rows follow in one transaction, and if that fails the landlord rows written
 * here are deleted again, so no half-joined person is left behind.
 */
final class EnrolInTenant
{
    /**
     * @template TResult
     *
     * @param  Closure(User): TResult  $writeTenantRows  run in a transaction with the tenant current
     * @return array{User, TResult}
     */
    public function handle(
        Tenant $tenant,
        string $email,
        string $name,
        MembershipStatus $status,
        ?User $invitedBy,
        Closure $writeTenantRows,
    ): array {
        [$user, $membership, $createdUser] = DB::connection('landlord')->transaction(function () use ($tenant, $email, $name, $status, $invitedBy): array {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $createdUser = $user === null;
            $user ??= User::query()->create(['email' => $email, 'name' => $name]);

            $membership = Membership::query()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'status' => $status,
                'invited_by' => $invitedBy?->id,
                'accepted_at' => $status === MembershipStatus::Active && $invitedBy === null ? now() : null,
            ]);

            return [$user, $membership, $createdUser];
        });

        try {
            $result = $tenant->execute(fn () => DB::connection('tenant')->transaction(fn () => $writeTenantRows($user)));
        } catch (Throwable $exception) {
            DB::connection('landlord')->transaction(function () use ($membership, $user, $createdUser): void {
                $membership->delete();

                if ($createdUser) {
                    $user->delete();
                }
            });

            throw $exception;
        }

        return [$user, $result];
    }
}
