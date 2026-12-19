<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Accounts\CloseAccount;
use App\Actions\Tenants\CreateTenant;
use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Provisioning\TenantProvisioner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * The standard world shared by Pest and the Playwright lanes: the template, two customer tenants and
 * one person for each role and edge case. Names start with the role, so typing the role
 * finds the person. See docs/specs/01-tenancy-auth-people.md, "Base seed".
 */
class BaseWorldSeeder extends Seeder
{
    public const string PASSWORD = 'briefish-dev-password';

    public const string START_DAY = '2026-01-05';

    /**
     * Membership statuses: an active membership whose member is still `invited` is a new
     * account that hasn't logged in yet; a `pending` membership is an existing account
     * that hasn't accepted the invitation.
     *
     * @var array<string, array{name: string, superuser?: bool, closed?: bool, never_logged_in?: bool, tenants: array<string, array{role: Role, membership?: MembershipStatus|null, member?: MemberStatus, freelancer?: bool}>}>
     */
    public const array PEOPLE = [
        'super.sam@briefish.test' => ['name' => 'Super Sam', 'superuser' => true, 'tenants' => []],
        'admin.ada@acme.test' => ['name' => 'Admin Ada', 'tenants' => ['acme' => ['role' => Role::TenantAdmin]]],
        'planner.pia@acme.test' => ['name' => 'Planner Pia', 'tenants' => [
            'acme' => ['role' => Role::Planner],
            'zenith' => ['role' => Role::Planner, 'membership' => MembershipStatus::Pending, 'member' => MemberStatus::Invited],
        ]],
        'creator.cai@acme.test' => ['name' => 'Creator Cai', 'tenants' => ['acme' => ['role' => Role::Creator]]],
        'freelancer.fay@acme.test' => ['name' => 'Freelancer Fay', 'tenants' => ['acme' => ['role' => Role::Creator, 'freelancer' => true]]],
        'briefer.bo@acme.test' => ['name' => 'Briefer Bo', 'tenants' => ['acme' => ['role' => Role::Briefer]]],
        'invited.ivy@acme.test' => ['name' => 'Invited Ivy', 'never_logged_in' => true, 'tenants' => [
            'acme' => ['role' => Role::Creator, 'member' => MemberStatus::Invited],
        ]],
        'multi.max@briefish.test' => ['name' => 'Multi Max', 'tenants' => [
            'acme' => ['role' => Role::Planner],
            'zenith' => ['role' => Role::Creator],
        ]],
        'admin.zed@zenith.test' => ['name' => 'Admin Zed', 'tenants' => ['zenith' => ['role' => Role::TenantAdmin]]],
        'planner.zoe@zenith.test' => ['name' => 'Planner Zoe', 'tenants' => ['zenith' => ['role' => Role::Planner]]],
        'closed.cleo@acme.test' => ['name' => 'Closed Cleo', 'closed' => true, 'tenants' => [
            'acme' => ['role' => Role::Creator, 'membership' => null, 'member' => MemberStatus::Removed],
        ]],
    ];

    public function __construct(
        private readonly CreateTenant $createTenant,
        private readonly TenantProvisioner $provisioner,
        private readonly CloseAccount $closeAccount,
    ) {}

    public function run(): void
    {
        $password = Hash::make(self::PASSWORD);
        $joined = CarbonImmutable::parse(self::START_DAY.' 09:00', 'UTC');
        $tenants = $this->provisionTenants();

        foreach (self::PEOPLE as $email => $person) {
            $neverLoggedIn = $person['never_logged_in'] ?? false;
            $closed = $person['closed'] ?? false;

            $user = new User(['email' => $email, 'name' => $person['name']]);
            $user->password = $neverLoggedIn || $closed ? null : $password;
            $user->is_superuser = $person['superuser'] ?? false;
            $user->last_login_at = $neverLoggedIn ? null : $joined;
            $user->save();

            foreach ($person['tenants'] as $subdomain => $place) {
                $tenant = $tenants[$subdomain];
                $membershipStatus = array_key_exists('membership', $place) ? $place['membership'] : MembershipStatus::Active;
                $memberStatus = $place['member'] ?? MemberStatus::Active;

                if ($membershipStatus !== null) {
                    Membership::query()->create([
                        'user_id' => $user->id,
                        'tenant_id' => $tenant->id,
                        'status' => $membershipStatus,
                        'accepted_at' => $membershipStatus === MembershipStatus::Active && ! $neverLoggedIn ? $joined : null,
                    ]);
                }

                $tenant->execute(function () use ($user, $place, $memberStatus, $joined): void {
                    $member = Member::query()->create([
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'status' => $memberStatus,
                        'is_freelancer' => $place['freelancer'] ?? false,
                        'start_on' => self::START_DAY,
                        'joined_at' => $memberStatus === MemberStatus::Invited ? null : $joined,
                        'removed_at' => $memberStatus === MemberStatus::Removed ? $joined->addMonth() : null,
                    ]);

                    // A removed member's role is cleared (spec P7).
                    if ($memberStatus !== MemberStatus::Removed) {
                        $member->assignRole($place['role']->value);
                    }
                });
            }

            if ($closed) {
                $this->closeAccount->handle($user);
            }
        }
    }

    /** @return array<string, Tenant> */
    private function provisionTenants(): array
    {
        $tenants = [
            'template' => $this->createTenant->template(),
            'acme' => $this->createTenant->handle('acme', 'Acme'),
            'zenith' => $this->createTenant->handle('zenith', 'Zenith'),
        ];

        foreach ($tenants as $tenant) {
            $this->provisioner->provision($tenant);

            if ($tenant->status !== TenantStatus::Active) {
                throw new RuntimeException("Provisioning {$tenant->subdomain} failed: {$tenant->provisioning_error}");
            }
        }

        return $tenants;
    }
}
