<?php

declare(strict_types=1);

use App\Brands\BrandAccess;
use App\Data\PersonReferenceData;
use App\Http\Controllers\PeopleController;
use App\Models\Brand;
use App\Models\Member;
use App\Models\User;
use App\People\PersonReferences;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/** @return list<string> */
function listedNames(string $query = ''): array
{
    $names = [];

    test()->actingAs(account('admin.ada@acme.test'))
        ->get(tenantUrl('acme', '/people'.$query))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$names) {
            $names = array_column($page->toArray()['props']['people']['data'], 'name');
        });

    return $names;
}

it('P1: lists the people who are not removed, leaving out Superusers\' hidden rows', function () {
    inTenant('acme', fn () => Member::query()->create(['id' => account('super.sam@briefish.test')->id, 'name' => 'Super Sam', 'email' => 'super.sam@briefish.test', 'status' => 'active', 'kind' => 'superuser']));

    expect(listedNames())->toBe(['Admin Ada', 'Briefer Bo', 'Creator Cai', 'Freelancer Fay', 'Invited Ivy', 'Multi Max', 'Planner Pia']);
});

it('P1: shows each person\'s details, with invited people as invited', function () {
    $this->actingAs(account('admin.ada@acme.test'))->get(tenantUrl('acme', '/people'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('people/index')
        ->where('people.data.3.name', 'Freelancer Fay')
        ->where('people.data.3.email', 'freelancer.fay@acme.test')
        ->where('people.data.3.role', 'creator')
        ->where('people.data.3.status', 'active')
        ->where('people.data.3.isFreelancer', true)
        ->where('people.data.3.startOn', '2026-01-05')
        ->where('people.data.3.brands.0.name', 'Acme Cola')
        ->where('people.data.4.name', 'Invited Ivy')
        ->where('people.data.4.status', 'invited'));
});

it('P1: searches by name and email, and filters by role, brand and status', function (string $query, array $names) {
    expect(listedNames($query))->toBe($names);
})->with([
    'name' => ['?search=planner', ['Planner Pia']],
    'email' => ['?search=fay@', ['Freelancer Fay']],
    'wildcards taken literally' => ['?search=%25', []],
    'role' => ['?role=creator', ['Creator Cai', 'Freelancer Fay', 'Invited Ivy']],
    'status' => ['?status=invited', ['Invited Ivy']],
    'role and search' => ['?role=creator&search=cai', ['Creator Cai']],
]);

it('P1: filters by brand grant', function () {
    expect(listedNames('?brand='.acmeBrandId('Acme Snacks')))->toBe(['Multi Max']);
});

it('P1: pages the list', function () {
    inTenant('acme', function () {
        foreach (range(1, PeopleController::PER_PAGE) as $n) {
            Member::query()->create(['id' => (string) Str::uuid7(), 'name' => sprintf('Extra %02d', $n), 'email' => "extra{$n}@acme.test", 'status' => 'active']);
        }
    });

    expect(listedNames())->toHaveCount(PeopleController::PER_PAGE)
        ->and(listedNames('?page=2'))->toHaveCount(7);
});

it('P1: needs people.manage', function () {
    $this->actingAs(account('planner.pia@acme.test'))->get(tenantUrl('acme', '/people'))->assertForbidden();
});

it('P8: gives other members only the short profile', function () {
    $this->actingAs(account('planner.pia@acme.test'))
        ->get(tenantUrl('acme', '/people/'.account('creator.cai@acme.test')->id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('people/show')
            ->where('person', ['id' => account('creator.cai@acme.test')->id, 'name' => 'Creator Cai', 'role' => 'creator']));
});

it('P8, X6: gives the full profile to the person themselves and to people.manage', function (string $viewer) {
    $cai = account('creator.cai@acme.test');

    $this->actingAs(account($viewer))
        ->get(tenantUrl('acme', '/people/'.$cai->id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('person.email', 'creator.cai@acme.test')
            ->where('person.brands.0.name', 'Acme Cola')
            ->where('person.capacityHours', null)
            ->where('person.startOn', '2026-01-05')
            ->where('person.memberSince', fn (string $at): bool => str_starts_with($at, '2026-01-05'))
            ->where('person.lastLoginAt', fn (string $at): bool => str_starts_with($at, '2026-01-05')));
})->with(['creator.cai@acme.test', 'admin.ada@acme.test', 'super.sam@briefish.test']);

it('P9: finds the members who can see a brand', function (string $brand, array $names) {
    $members = inTenant('acme', fn (): array => app(BrandAccess::class)
        ->membersWhoCanSee(Brand::query()->withoutGlobalScopes()->where('name', $brand)->sole())
        ->orderBy('name')
        ->pluck('name')
        ->all());

    expect($members)->toBe($names);
})->with([
    ['Acme Cola', ['Admin Ada', 'Briefer Bo', 'Creator Cai', 'Freelancer Fay', 'Multi Max', 'Planner Pia']],
    ['Acme Snacks', ['Admin Ada', 'Multi Max']],
    ['Acme Legacy', ['Admin Ada']],
]);

it('P10: names removed and unknown people as no longer in the workspace', function () {
    $cai = account('creator.cai@acme.test')->id;
    $cleo = User::query()->where('name', 'Closed Cleo')->sole()->id;
    $unknown = (string) Str::uuid7();

    $references = inTenant('acme', fn (): array => app(PersonReferences::class)->resolve([$cai, $cleo, $unknown, 'junk']));

    expect(array_map(fn (PersonReferenceData $reference): array => [$reference->name, $reference->isFormer], $references))->toBe([
        $cai => ['Creator Cai', false],
        $cleo => ['Closed Cleo', true],
        $unknown => [PersonReferenceData::NO_LONGER_HERE, true],
        'junk' => [PersonReferenceData::NO_LONGER_HERE, true],
    ]);
});
