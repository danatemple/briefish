<?php

declare(strict_types=1);

use App\Actions\People\ChangeMemberRole;
use App\Actions\People\PersonDetails;
use App\Actions\People\UpdatePerson;
use App\Enums\Role;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** @param array<string, mixed> $changes */
function editInAcme(string $email, array $changes, string $actor = 'admin.ada@acme.test'): TestResponse
{
    $current = inTenant('acme', fn (): array => [
        'role' => memberFor($email)->roleName()?->value,
        'brands' => memberFor($email)->brands()->withoutGlobalScopes()->pluck('brands.id')->all(),
        'capacity_hours' => memberFor($email)->capacity_hours,
        'start_on' => memberFor($email)->start_on?->toDateString(),
        'is_freelancer' => memberFor($email)->is_freelancer,
    ]);

    return test()->actingAs(account($actor))->patch(tenantUrl('acme', '/people/'.account($email)->id), [...$current, ...$changes]);
}

/** @return array{role: ?Role, brands: list<string>, capacity: ?string, start: ?string, freelancer: bool, name: string} */
function acmeDetailsOf(string $email): array
{
    return inTenant('acme', fn (): array => [
        'role' => memberFor($email)->roleName(),
        'brands' => memberFor($email)->brands()->withoutGlobalScopes()->orderBy('name')->pluck('name')->all(),
        'capacity' => memberFor($email)->capacity_hours,
        'start' => memberFor($email)->start_on?->toDateString(),
        'freelancer' => memberFor($email)->is_freelancer,
        'name' => memberFor($email)->name,
    ]);
}

it('P3: changes role, brand grants, capacity, start day and the freelancer flag', function () {
    editInAcme('creator.cai@acme.test', [
        'brands' => [acmeBrandId('Acme Snacks'), acmeBrandId('Acme Legacy')],
        'capacity_hours' => '6',
        'start_on' => '2027-02-01',
        'is_freelancer' => true,
    ])->assertSessionHasNoErrors()->assertRedirect(tenantUrl('acme', '/people/'.account('creator.cai@acme.test')->id));

    expect(acmeDetailsOf('creator.cai@acme.test'))->toMatchArray([
        'role' => Role::Creator, 'brands' => ['Acme Legacy', 'Acme Snacks'], 'capacity' => '6.00', 'start' => '2027-02-01', 'freelancer' => true,
    ]);

    editInAcme('creator.cai@acme.test', ['role' => 'planner', 'is_freelancer' => false, 'capacity_hours' => null])->assertSessionHasNoErrors();

    expect(acmeDetailsOf('creator.cai@acme.test'))->toMatchArray(['role' => Role::Planner, 'capacity' => null]);
});

it('P3: leaves everything unchanged when one part fails', function () {
    $before = acmeDetailsOf('freelancer.fay@acme.test');

    editInAcme('freelancer.fay@acme.test', [
        'role' => 'creator',
        'capacity_hours' => '3',
        'brands' => [acmeBrandId('Acme Snacks'), (string) Str::uuid7()],
    ])->assertSessionHasErrors('action');

    expect(acmeDetailsOf('freelancer.fay@acme.test'))->toBe($before);
});

it('P3: leaves the role unchanged when a later part fails', function () {
    $before = acmeDetailsOf('creator.cai@acme.test');

    editInAcme('creator.cai@acme.test', ['role' => 'briefer', 'brands' => ['not-a-brand']])->assertSessionHasErrors('action');

    expect(acmeDetailsOf('creator.cai@acme.test'))->toBe($before);
});

it('P4: refuses the freelancer flag on a Planner', function () {
    editInAcme('planner.pia@acme.test', ['is_freelancer' => true])->assertSessionHasErrors(['is_freelancer' => PersonDetails::FREELANCER_ONLY_CREATOR]);
});

it('R6: refuses an edit that changes your own role', function () {
    editInAcme('admin.ada@acme.test', ['role' => 'planner'])->assertSessionHasErrors(['action' => ChangeMemberRole::OWN_ROLE]);

    expect(acmeDetailsOf('admin.ada@acme.test')['role'])->toBe(Role::TenantAdmin);
});

it('Q2: lets a Tenant Admin correct the name of someone still invited, on the account too', function () {
    editInAcme('invited.ivy@acme.test', ['name' => 'Invited Ivy-May'])->assertSessionHasNoErrors();

    expect(account('invited.ivy@acme.test')->name)->toBe('Invited Ivy-May')
        ->and(acmeDetailsOf('invited.ivy@acme.test')['name'])->toBe('Invited Ivy-May');
});

it('Q2: refuses a Tenant Admin changing the name of someone who has joined', function () {
    editInAcme('creator.cai@acme.test', ['name' => 'Someone Else'])->assertSessionHasErrors(['action' => UpdatePerson::NAME_NOT_YOURS]);

    expect(account('creator.cai@acme.test')->name)->toBe('Creator Cai');
});

it('Q2, X5: lets a Superuser change anyone\'s name, copied to every tenant they are in', function () {
    editInAcme('multi.max@briefish.test', ['name' => 'Multi Maxine'], 'super.sam@briefish.test')->assertSessionHasNoErrors();

    expect(account('multi.max@briefish.test')->name)->toBe('Multi Maxine')
        ->and(inTenant('zenith', fn (): string => memberFor('multi.max@briefish.test')->name))->toBe('Multi Maxine');
});

it('reaches only listed members by id', function (Closure $id) {
    $id = $id();

    $this->actingAs(account('admin.ada@acme.test'))->get(tenantUrl('acme', '/people/'.$id))->assertNotFound();
    $this->actingAs(account('admin.ada@acme.test'))->patch(tenantUrl('acme', '/people/'.$id), ['role' => 'briefer', 'brands' => []])->assertNotFound();
})->with([
    'removed' => fn (): string => User::query()->where('name', 'Closed Cleo')->sole()->id,
    'Superuser\'s hidden row' => function (): string {
        inTenant('acme', fn () => Member::query()->create(['id' => account('super.sam@briefish.test')->id, 'name' => 'Super Sam', 'email' => 'super.sam@briefish.test', 'status' => 'active', 'kind' => 'superuser']));

        return account('super.sam@briefish.test')->id;
    },
    'another tenant\'s member' => fn (): string => account('admin.zed@zenith.test')->id,
    'unknown' => fn (): string => (string) Str::uuid7(),
    'malformed' => fn (): string => 'not-an-id',
]);

it('needs people.manage to edit a person', function () {
    editInAcme('creator.cai@acme.test', ['capacity_hours' => '1'], 'planner.pia@acme.test')->assertForbidden();
});
