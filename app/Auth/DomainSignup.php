<?php

declare(strict_types=1);

namespace App\Auth;

use App\Actions\People\EnrolInTenant;
use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Spec SU2–SU4 (P-11): an address with no account, at a domain a tenant has listed,
 * can join that tenant as a Briefer by confirming a code.
 */
final class DomainSignup
{
    public function __construct(private readonly EnrolInTenant $enrol) {}

    public function tenantFor(string $email): ?Tenant
    {
        if (User::query()->where('email', $email)->exists()) {
            return null;
        }

        $tenant = Tenant::query()
            ->where('status', TenantStatus::Active)
            ->where('is_template', false)
            ->whereHas('emailDomains', fn ($domains) => $domains->where('domain', Str::after($email, '@')))
            ->first();

        // The tenant keeps a removed person's email on their member row, even after their
        // account is closed, so they can't come back this way (SU4).
        if ($tenant === null || $tenant->execute(fn (): bool => Member::query()->where('email', $email)->where('status', MemberStatus::Removed)->exists())) {
            return null;
        }

        return $tenant;
    }

    /** The name is made from the address; they can change it on their profile. */
    public function signUp(string $email, Tenant $tenant): User
    {
        $name = Str::of(Str::before($email, '@'))->replace(['.', '_', '-', '+'], ' ')->squish()->title()->toString();

        [$user] = $this->enrol->handle(
            $tenant,
            $email,
            $name === '' ? $email : $name,
            MembershipStatus::Active,
            null,
            function (User $user): void {
                $member = Member::query()->create([
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => MemberStatus::Active,
                    'start_on' => today()->toDateString(),
                    'joined_at' => now(),
                ]);
                $member->assignRole(Role::Briefer->value);
            },
        );

        return $user;
    }
}
