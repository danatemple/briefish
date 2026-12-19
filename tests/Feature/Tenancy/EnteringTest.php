<?php

declare(strict_types=1);

use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Enums\TenantStatus;
use App\Models\Member;
use App\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\Models\TestWidget;

beforeEach(function () {
    registerTenantTestRoutes();
    Mail::fake();
});

function putTenantIn(string $state): string
{
    match ($state) {
        'active', 'template' => null,
        'deleted' => tenant('acme')->delete(),
        default => tenant('acme')->update(['status' => TenantStatus::from($state)]),
    };

    return $state === 'template' ? 'template' : 'acme';
}

it('E1: takes the tenant only from the host, whatever else the request says', function () {
    $this->actingAs(account('multi.max@briefish.test'))
        ->withHeader('X-Tenant', 'zenith')
        ->withSession(['tenant' => 'zenith'])
        ->get(tenantUrl('acme', '/_test/current?tenant=zenith&tenantId='.tenant('zenith')->id))
        ->assertOk()
        ->assertContent('acme');
});

it('E2: sends a guest to the apex login, then back to the tenant page', function () {
    $browser = browser();
    $browser->get(tenantUrl('acme', '/_test/current'))->assertRedirect(route('login'));

    $browser->post('/login/password', ['email' => 'admin.ada@acme.test', 'password' => 'briefish-dev-password'])
        ->assertRedirect(tenantUrl('acme', '/_test/current'));
});

it('E3: lets each kind of user into each tenant state only as the rules allow', function (string $state, string $email, bool $enters) {
    $subdomain = putTenantIn($state);

    $response = $this->actingAs(account($email))->get(tenantUrl($subdomain, '/_test/current'));

    $enters ? $response->assertOk()->assertContent($subdomain) : $response->assertNotFound();
})->with([
    'member, active' => ['active', 'admin.ada@acme.test', true],
    'member, deactivated' => ['deactivated', 'admin.ada@acme.test', false],
    'member, deleted' => ['deleted', 'admin.ada@acme.test', false],
    'member, provisioning' => ['provisioning', 'admin.ada@acme.test', false],
    'member, failed' => ['failed', 'admin.ada@acme.test', false],
    'member, template' => ['template', 'admin.ada@acme.test', false],
    'superuser, active' => ['active', 'super.sam@briefish.test', true],
    'superuser, deactivated' => ['deactivated', 'super.sam@briefish.test', true],
    'superuser, deleted' => ['deleted', 'super.sam@briefish.test', false],
    'superuser, provisioning' => ['provisioning', 'super.sam@briefish.test', false],
    'superuser, failed' => ['failed', 'super.sam@briefish.test', false],
    'superuser, template' => ['template', 'super.sam@briefish.test', true],
    'non-member, active' => ['active', 'admin.zed@zenith.test', false],
]);

it('E4: refuses with the same 404 whatever the reason, including tenants that don\'t exist', function () {
    $refusals = [
        'unknown subdomain' => fn () => $this->actingAs(account('admin.ada@acme.test'))->get(tenantUrl('nope', '/_test/current')),
        'non-member' => fn () => $this->actingAs(account('admin.zed@zenith.test'))->get(tenantUrl('acme', '/_test/current')),
        'pending member' => fn () => $this->actingAs(account('planner.pia@acme.test'))->get(tenantUrl('zenith', '/_test/current')),
        'removed member' => function () {
            inTenant('acme', fn () => Member::query()->whereKey(account('creator.cai@acme.test')->id)->update(['status' => MemberStatus::Removed]));

            return $this->actingAs(account('creator.cai@acme.test'))->get(tenantUrl('acme', '/_test/current'));
        },
        'deactivated' => function () {
            tenant('zenith')->update(['status' => TenantStatus::Deactivated]);

            return $this->actingAs(account('admin.zed@zenith.test'))->get(tenantUrl('zenith', '/_test/current'));
        },
        'deleted' => function () {
            tenant('acme')->delete();

            return $this->actingAs(account('admin.ada@acme.test'))->get(tenantUrl('acme', '/_test/current'));
        },
    ];

    $answers = collect($refusals)->map(function (Closure $request): array {
        $response = $request();

        return [$response->getStatusCode(), $response->getContent()];
    });

    expect($answers->unique()->count())->toBe(1)
        ->and($answers->first()[0])->toBe(404);
});

it('E4: sends a guest to login whether or not the tenant exists', function () {
    browser()->get(tenantUrl('nope'))->assertRedirect(route('login'));
    browser()->get(tenantUrl('acme'))->assertRedirect(route('login'));
});

it('E6: the first entry activates an invited member; later entries keep the join date', function () {
    $this->freezeSecond();
    $ivy = account('invited.ivy@acme.test');
    $browser = codeLoggedInBrowserFor('invited.ivy@acme.test');

    $browser->get(tenantUrl('acme', '/_test/current'))->assertOk();
    $joined = now();
    $this->travel(1)->day();
    codeLoggedInBrowserFor('invited.ivy@acme.test')->get(tenantUrl('acme', '/_test/current'))->assertOk();

    [$status, $joinedAt] = inTenant('acme', function () use ($ivy): array {
        $member = Member::query()->findOrFail($ivy->id);

        return [$member->status, $member->joined_at];
    });
    expect($status)->toBe(MemberStatus::Active)
        ->and($joinedAt?->equalTo($joined))->toBeTrue();
});

it('E6: records the tenant and the entry time once per session', function () {
    $this->freezeSecond();
    $max = account('multi.max@briefish.test');
    $browser = loggedInBrowser('multi.max@briefish.test');

    $browser->get(tenantUrl('zenith', '/_test/current'))->assertOk();
    $firstEntry = now();
    $this->travel(1)->hour();
    $browser->get(tenantUrl('zenith', '/_test/current'))->assertOk();

    $membership = $max->memberships()->where('tenant_id', tenant('zenith')->id)->sole();
    expect($max->refresh()->last_tenant_id)->toBe(tenant('zenith')->id)
        ->and($membership->last_entered_at?->equalTo($firstEntry))->toBeTrue();
});

it('E7: gives a Superuser a hidden member row on entry, refreshing its name each session', function () {
    $sam = account('super.sam@briefish.test');
    loggedInBrowser('super.sam@briefish.test')->get(tenantUrl('acme', '/_test/current'))->assertOk();

    $sam->update(['name' => 'Super Samuel']);
    loggedInBrowser('super.sam@briefish.test')->get(tenantUrl('acme', '/_test/current'))->assertOk();

    $member = inTenant('acme', fn () => Member::query()->findOrFail($sam->id));
    expect($member->kind)->toBe(MemberKind::Superuser)
        ->and($member->name)->toBe('Super Samuel')
        ->and(inTenant('zenith', fn () => Member::query()->find($sam->id)))->toBeNull();
});

it('E8: two tenants open in one session each write to their own database', function () {
    $browser = loggedInBrowser('multi.max@briefish.test');

    $browser->post(tenantUrl('acme', '/_test/widgets'))->assertContent('acme');
    $browser->post(tenantUrl('zenith', '/_test/widgets'))->assertContent('zenith');
    $browser->post(tenantUrl('acme', '/_test/widgets'))->assertContent('acme');

    expect(inTenant('acme', fn () => TestWidget::query()->count()))->toBe(2)
        ->and(inTenant('zenith', fn () => TestWidget::query()->count()))->toBe(1)
        ->and(Tenant::current())->toBeNull();
});

it('E9: refuses from the next request once the membership ends or the tenant is deactivated', function () {
    $browser = loggedInBrowser('multi.max@briefish.test');
    $browser->get(tenantUrl('acme', '/_test/current'))->assertOk();
    $browser->get(tenantUrl('zenith', '/_test/current'))->assertOk();

    account('multi.max@briefish.test')->memberships()->where('tenant_id', tenant('zenith')->id)->delete();
    $this->artisan('tenant:deactivate', ['subdomain' => 'acme'])->assertSuccessful();

    $browser->get(tenantUrl('zenith', '/_test/current'))->assertNotFound();
    $browser->get(tenantUrl('acme', '/_test/current'))->assertNotFound();
});
