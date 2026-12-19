<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Accounts\CloseAccount;
use App\Actions\People\SetBrandGrants;
use App\Actions\Tenants\CreateTenant;
use App\Enums\MembershipStatus;
use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Models\Brand;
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
     * @var array<string, array{name: string, superuser?: bool, closed?: bool, never_logged_in?: bool, tenants: array<string, array{role: Role, membership?: MembershipStatus|null, member?: MemberStatus, freelancer?: bool, brands?: list<string>}>}>
     */
    public const array PEOPLE = [
        'super.sam@briefish.test' => ['name' => 'Super Sam', 'superuser' => true, 'tenants' => []],
        'admin.ada@acme.test' => ['name' => 'Admin Ada', 'tenants' => ['acme' => ['role' => Role::TenantAdmin]]],
        'planner.pia@acme.test' => ['name' => 'Planner Pia', 'tenants' => [
            'acme' => ['role' => Role::Planner, 'brands' => ['Acme Cola']],
            'zenith' => ['role' => Role::Planner, 'membership' => MembershipStatus::Pending, 'member' => MemberStatus::Invited],
        ]],
        'creator.cai@acme.test' => ['name' => 'Creator Cai', 'tenants' => ['acme' => ['role' => Role::Creator, 'brands' => ['Acme Cola']]]],
        'freelancer.fay@acme.test' => ['name' => 'Freelancer Fay', 'tenants' => ['acme' => ['role' => Role::Creator, 'freelancer' => true, 'brands' => ['Acme Cola']]]],
        'briefer.bo@acme.test' => ['name' => 'Briefer Bo', 'tenants' => ['acme' => ['role' => Role::Briefer, 'brands' => ['Acme Cola']]]],
        'invited.ivy@acme.test' => ['name' => 'Invited Ivy', 'never_logged_in' => true, 'tenants' => [
            'acme' => ['role' => Role::Creator, 'member' => MemberStatus::Invited],
        ]],
        'multi.max@briefish.test' => ['name' => 'Multi Max', 'tenants' => [
            'acme' => ['role' => Role::Planner, 'brands' => ['Acme Cola', 'Acme Snacks']],
            'zenith' => ['role' => Role::Creator, 'brands' => ['Zenith Air']],
        ]],
        'admin.zed@zenith.test' => ['name' => 'Admin Zed', 'tenants' => ['zenith' => ['role' => Role::TenantAdmin]]],
        'planner.zoe@zenith.test' => ['name' => 'Planner Zoe', 'tenants' => ['zenith' => ['role' => Role::Planner, 'brands' => ['Zenith Air']]]],
        'closed.cleo@acme.test' => ['name' => 'Closed Cleo', 'closed' => true, 'tenants' => [
            'acme' => ['role' => Role::Creator, 'membership' => null, 'member' => MemberStatus::Removed],
        ]],
    ];

    /** @var array<string, list<array{name: string, colour: string, archived?: bool}>> */
    public const array BRANDS = [
        'acme' => [
            ['name' => 'Acme Cola', 'colour' => '#d62828'],
            ['name' => 'Acme Snacks', 'colour' => '#f4a261'],
            ['name' => 'Acme Legacy', 'colour' => '#6c757d', 'archived' => true],
        ],
        'zenith' => [
            ['name' => 'Zenith Air', 'colour' => '#1d70b8'],
        ],
    ];

    /** @var array<string, list<string>> */
    public const array EMAIL_DOMAINS = ['acme' => ['acme.test']];

    /** Who grants brands and lists email domains in each tenant, so those rows name a real person. */
    private const array GRANTED_BY = ['acme' => 'admin.ada@acme.test', 'zenith' => 'admin.zed@zenith.test'];

    public function __construct(
        private readonly CreateTenant $createTenant,
        private readonly TenantProvisioner $provisioner,
        private readonly CloseAccount $closeAccount,
        private readonly SetBrandGrants $setBrandGrants,
    ) {}

    public function run(): void
    {
        $password = Hash::make(self::PASSWORD);
        $joined = CarbonImmutable::parse(self::START_DAY.' 09:00', 'UTC');
        $tenants = $this->provisionTenants();
        $this->createBrands($tenants);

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

        $this->grantBrands($tenants);

        foreach (self::EMAIL_DOMAINS as $subdomain => $domains) {
            foreach ($domains as $domain) {
                $tenants[$subdomain]->emailDomains()->create([
                    'domain' => $domain,
                    'created_by' => User::query()->where('email', self::GRANTED_BY[$subdomain])->value('id'),
                ]);
            }
        }
    }

    /** @param array<string, Tenant> $tenants */
    private function createBrands(array $tenants): void
    {
        foreach (self::BRANDS as $subdomain => $brands) {
            $tenants[$subdomain]->execute(function () use ($brands): void {
                foreach ($brands as $brand) {
                    $record = new Brand(['name' => $brand['name'], 'colour' => $brand['colour']]);
                    $record->archived_at = ($brand['archived'] ?? false) ? now() : null;
                    $record->save();
                }
            });
        }
    }

    /** @param array<string, Tenant> $tenants */
    private function grantBrands(array $tenants): void
    {
        foreach (self::PEOPLE as $email => $person) {
            foreach ($person['tenants'] as $subdomain => $place) {
                if (($place['brands'] ?? []) === []) {
                    continue;
                }

                $tenants[$subdomain]->execute(fn () => $this->setBrandGrants->handle(
                    User::query()->where('email', self::GRANTED_BY[$subdomain])->firstOrFail(),
                    Member::query()->where('email', $email)->firstOrFail(),
                    array_values(Brand::query()->whereIn('name', $place['brands'])->get()->map(fn (Brand $brand): string => $brand->id)->all()),
                ));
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
