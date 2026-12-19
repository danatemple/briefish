<?php

declare(strict_types=1);

use App\Http\Controllers\BrandController;
use App\Models\Brand;
use Inertia\Testing\AssertableInertia;

function acmeBrand(string $name): Brand
{
    return inTenant('acme', fn (): Brand => Brand::query()->withoutGlobalScopes()->where('name', $name)->firstOrFail());
}

function acmeBrandIsArchived(string $name): bool
{
    return inTenant('acme', fn (): bool => acmeBrand($name)->isArchived());
}

it('B1: lists every brand to a Tenant Admin, archived ones last', function () {
    $this->actingAs(account('admin.ada@acme.test'))->get(tenantUrl('acme', '/brands'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('brands/index')
        ->where('brands.0.name', 'Acme Cola')
        ->where('brands.1.name', 'Acme Snacks')
        ->where('brands.2.name', 'Acme Legacy')
        ->where('brands.2.isArchived', true)
        ->has('brands', 3));
});

it('B1: creates a brand', function () {
    $this->actingAs(account('admin.ada@acme.test'))
        ->post(tenantUrl('acme', '/brands'), ['name' => 'Acme Water', 'colour' => '#00AAFF'])
        ->assertRedirect(tenantUrl('acme', '/brands'));

    expect(acmeBrand('Acme Water')->colour)->toBe('#00aaff');
});

it('B1: renames and recolours a brand', function () {
    $this->actingAs(account('admin.ada@acme.test'))
        ->patch(tenantUrl('acme', '/brands/'.acmeBrand('Acme Snacks')->id), ['name' => 'Acme Crisps'])
        ->assertRedirect();
    $this->actingAs(account('admin.ada@acme.test'))
        ->patch(tenantUrl('acme', '/brands/'.acmeBrand('Acme Crisps')->id), ['colour' => '#123456'])
        ->assertRedirect();

    expect(acmeBrand('Acme Crisps')->colour)->toBe('#123456');
});

it('B1: archives and unarchives a brand', function () {
    $id = acmeBrand('Acme Snacks')->id;
    $ada = account('admin.ada@acme.test');

    $this->actingAs($ada)->post(tenantUrl('acme', "/brands/{$id}/archive"))->assertRedirect();
    expect(acmeBrandIsArchived('Acme Snacks'))->toBeTrue();

    $this->actingAs($ada)->post(tenantUrl('acme', "/brands/{$id}/unarchive"))->assertRedirect();
    expect(acmeBrandIsArchived('Acme Snacks'))->toBeFalse();
});

it('B1: refuses a name another brand has, ignoring case, archived brands included', function (string $name) {
    $this->actingAs(account('admin.ada@acme.test'))
        ->post(tenantUrl('acme', '/brands'), ['name' => $name, 'colour' => '#000000'])
        ->assertSessionHasErrors(['name' => BrandController::NAME_TAKEN]);
    $this->actingAs(account('admin.ada@acme.test'))
        ->patch(tenantUrl('acme', '/brands/'.acmeBrand('Acme Snacks')->id), ['name' => $name])
        ->assertSessionHasErrors(['name' => BrandController::NAME_TAKEN]);
})->with(['acme cola', 'ACME LEGACY']);

it('B1: lets a brand keep its own name with different capitals', function () {
    $this->actingAs(account('admin.ada@acme.test'))
        ->patch(tenantUrl('acme', '/brands/'.acmeBrand('Acme Snacks')->id), ['name' => 'ACME Snacks'])
        ->assertSessionHasNoErrors();

    expect(acmeBrand('ACME Snacks')->exists)->toBeTrue();
});

it('B1: allows the same brand name in another tenant', function () {
    $this->actingAs(account('admin.zed@zenith.test'))
        ->post(tenantUrl('zenith', '/brands'), ['name' => 'Acme Cola', 'colour' => '#000000'])
        ->assertSessionHasNoErrors();
});

it('B1: refuses a colour that is not a hex colour', function (string $colour) {
    $this->actingAs(account('admin.ada@acme.test'))
        ->post(tenantUrl('acme', '/brands'), ['name' => 'Acme Water', 'colour' => $colour])
        ->assertSessionHasErrors('colour');
})->with(['red', '#fff', '#12345g', '']);

it('B1: has no way to delete a brand', function () {
    $this->actingAs(account('admin.ada@acme.test'))
        ->delete(tenantUrl('acme', '/brands/'.acmeBrand('Acme Snacks')->id))
        ->assertMethodNotAllowed();
});

it('B1: lets a Superuser manage brands', function () {
    $this->actingAs(account('super.sam@briefish.test'))
        ->post(tenantUrl('acme', '/brands'), ['name' => 'Acme Water', 'colour' => '#00aaff'])
        ->assertRedirect();

    expect(acmeBrand('Acme Water')->exists)->toBeTrue();
});

it('B1: refuses brand management to everyone else', function (string $email) {
    $user = account($email);
    $cola = acmeBrand('Acme Cola')->id;

    $this->actingAs($user)->get(tenantUrl('acme', '/brands'))->assertForbidden();
    $this->actingAs($user)->post(tenantUrl('acme', '/brands'), ['name' => 'Acme Water', 'colour' => '#00aaff'])->assertForbidden();
    $this->actingAs($user)->patch(tenantUrl('acme', "/brands/{$cola}"), ['name' => 'Renamed'])->assertForbidden();
    $this->actingAs($user)->post(tenantUrl('acme', "/brands/{$cola}/archive"))->assertForbidden();
    $this->actingAs($user)->post(tenantUrl('acme', "/brands/{$cola}/unarchive"))->assertForbidden();

    expect(acmeBrandIsArchived('Acme Cola'))->toBeFalse()
        ->and(inTenant('acme', fn (): int => Brand::query()->withoutGlobalScopes()->count()))->toBe(3);
})->with(['planner.pia@acme.test', 'creator.cai@acme.test', 'briefer.bo@acme.test']);
