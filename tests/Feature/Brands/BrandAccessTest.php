<?php

declare(strict_types=1);

use App\Brands\BrandAccess;
use App\Http\Middleware\EnterTenant;
use App\Models\Brand;
use App\Models\Member;
use App\Rules\AssignableBrand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Fixtures\Models\TestBrandItem;

function acmeBrandId(string $name): string
{
    return inTenant('acme', fn (): string => Brand::query()->withoutGlobalScopes()->where('name', $name)->value('id'));
}

/** @return array<string, string> item name => id, one item per acme brand */
function seedAcmeItems(): array
{
    return inTenant('acme', fn (): array => collect(['Acme Cola', 'Acme Snacks', 'Acme Legacy'])
        ->mapWithKeys(fn (string $brand): array => [
            "{$brand} item" => TestBrandItem::query()->create(['brand_id' => acmeBrandId($brand), 'name' => "{$brand} item"])->id,
        ])
        ->all());
}

function revokeAcmeGrants(string $email): void
{
    inTenant('acme', fn () => DB::connection('tenant')->table('brand_member')->where('member_id', account($email)->id)->delete());
}

beforeEach(function () {
    Route::domain('{tenant}.'.config()->string('tenancy.apex_domain'))
        ->middleware(['web', 'auth', EnterTenant::class])
        ->group(function () {
            Route::get('/_test/items', fn (Request $request) => TestBrandItem::query()
                ->when($request->query('search'), fn ($query, $search) => $query->where('name', 'ilike', "%{$search}%"))
                ->orderBy('name')
                ->pluck('name'));
            Route::get('/_test/items/{item}', fn (TestBrandItem $item) => ['name' => $item->name, 'brand' => $item->brand->name]);
            Route::post('/_test/items', function (Request $request) {
                $validated = $request->validate(['name' => 'required', 'brand_id' => ['required', new AssignableBrand($request->user())]]);

                return TestBrandItem::query()->create($validated)->id;
            });
            Route::patch('/_test/items/{item}', function (Request $request, TestBrandItem $item) {
                $item->update($request->validate(['brand_id' => ['required', new AssignableBrand($request->user())]]));
            });
        });
});

it('B2: shows each member the brands they can see', function (string $email, array $brands) {
    $user = account($email);

    expect(inTenant('acme', fn (): array => app(BrandAccess::class)->visibleTo(Brand::query(), $user)->orderBy('name')->pluck('name')->all()))->toBe($brands);
})->with([
    'Tenant Admin without grants' => ['admin.ada@acme.test', ['Acme Cola', 'Acme Legacy', 'Acme Snacks']],
    'Superuser' => ['super.sam@briefish.test', ['Acme Cola', 'Acme Legacy', 'Acme Snacks']],
    'Planner with one grant' => ['planner.pia@acme.test', ['Acme Cola']],
    'Planner with two grants' => ['multi.max@briefish.test', ['Acme Cola', 'Acme Snacks']],
    'Creator with one grant' => ['creator.cai@acme.test', ['Acme Cola']],
    'Briefer with one grant' => ['briefer.bo@acme.test', ['Acme Cola']],
    'Creator invited, without grants' => ['invited.ivy@acme.test', []],
    'member of another tenant' => ['admin.zed@zenith.test', []],
]);

it('B2: limits every brand query to what the logged-in member can see', function () {
    $this->actingAs(account('multi.max@briefish.test'));

    expect(inTenant('acme', fn (): array => Brand::query()->orderBy('name')->pluck('name')->all()))->toBe(['Acme Cola', 'Acme Snacks'])
        ->and(inTenant('acme', fn (): ?Brand => Brand::query()->find(acmeBrandId('Acme Legacy'))))->toBeNull();
});

it('B2: shows nothing to a member whose grants are taken away', function (string $email) {
    revokeAcmeGrants($email);

    expect(inTenant('acme', fn (): int => app(BrandAccess::class)->visibleTo(Brand::query(), account($email))->count()))->toBe(0);
})->with(['planner.pia@acme.test', 'creator.cai@acme.test', 'briefer.bo@acme.test']);

it('B2: shows nothing to a removed member, even with grants left on them', function () {
    $cai = account('creator.cai@acme.test');

    inTenant('acme', function () use ($cai) {
        Member::query()->whereKey($cai->id)->update(['status' => 'removed']);

        expect(app(BrandAccess::class)->visibleTo(Brand::query(), $cai)->count())->toBe(0);
    });
});

it('B3: lists and searches only items in brands the member can see', function () {
    seedAcmeItems();

    $this->actingAs(account('planner.pia@acme.test'))->get(tenantUrl('acme', '/_test/items'))->assertExactJson(['Acme Cola item']);
    $this->actingAs(account('planner.pia@acme.test'))->get(tenantUrl('acme', '/_test/items?search=snacks'))->assertExactJson([]);
    $this->actingAs(account('admin.ada@acme.test'))->get(tenantUrl('acme', '/_test/items?search=snacks'))->assertExactJson(['Acme Snacks item']);
});

it('B3: finds an item by id only in a brand the member can see', function () {
    $items = seedAcmeItems();
    $pia = account('planner.pia@acme.test');

    $this->actingAs($pia)->get(tenantUrl('acme', '/_test/items/'.$items['Acme Cola item']))
        ->assertOk()
        ->assertExactJson(['name' => 'Acme Cola item', 'brand' => 'Acme Cola']);

    expect(inTenant('acme', fn () => app(BrandAccess::class)->visibleTo(TestBrandItem::query(), $pia)->find($items['Acme Snacks item'])))->toBeNull();
});

it('B4: answers an item in an unseen brand exactly as one that does not exist, without the brand name', function () {
    config(['app.debug' => false]);
    $items = seedAcmeItems();
    $pia = account('planner.pia@acme.test');

    $hidden = $this->actingAs($pia)->get(tenantUrl('acme', '/_test/items/'.$items['Acme Snacks item']));
    $missing = $this->actingAs($pia)->get(tenantUrl('acme', '/_test/items/'.Str::uuid7()));

    $hidden->assertNotFound()->assertDontSee('Acme Snacks');
    expect($hidden->getContent())->toBe($missing->getContent());
});

it('B5: creates an item only in a brand the member can see, refusing others as if they did not exist', function () {
    $pia = account('planner.pia@acme.test');

    $this->actingAs($pia)->post(tenantUrl('acme', '/_test/items'), ['name' => 'New', 'brand_id' => acmeBrandId('Acme Cola')])->assertOk();

    foreach ([acmeBrandId('Acme Snacks'), (string) Str::uuid7(), 'not-a-uuid'] as $brandId) {
        $this->actingAs($pia)->post(tenantUrl('acme', '/_test/items'), ['name' => 'New', 'brand_id' => $brandId])
            ->assertSessionHasErrors(['brand_id' => AssignableBrand::MESSAGE]);
    }

    expect(inTenant('acme', fn (): int => TestBrandItem::query()->withoutGlobalScopes()->count()))->toBe(1);
});

it('B5: refuses an archived brand for new items, even to someone who sees every brand', function () {
    $this->actingAs(account('admin.ada@acme.test'))
        ->post(tenantUrl('acme', '/_test/items'), ['name' => 'New', 'brand_id' => acmeBrandId('Acme Legacy')])
        ->assertSessionHasErrors(['brand_id' => AssignableBrand::MESSAGE]);
});

it('B5: moves an item only into a brand the member can see', function () {
    $items = seedAcmeItems();
    $max = account('multi.max@briefish.test');

    $this->actingAs($max)->patch(tenantUrl('acme', '/_test/items/'.$items['Acme Cola item']), ['brand_id' => acmeBrandId('Acme Snacks')])
        ->assertSessionHasNoErrors();
    $this->actingAs(account('planner.pia@acme.test'))->patch(tenantUrl('acme', '/_test/items/'.$items['Acme Legacy item']), ['brand_id' => acmeBrandId('Acme Cola')])
        ->assertNotFound();
    $this->actingAs($max)->patch(tenantUrl('acme', '/_test/items/'.$items['Acme Snacks item']), ['brand_id' => acmeBrandId('Acme Legacy')])
        ->assertSessionHasErrors(['brand_id' => AssignableBrand::MESSAGE]);

    expect(inTenant('acme', fn (): array => TestBrandItem::query()->withoutGlobalScopes()->orderBy('name')->pluck('brand_id', 'name')->all()))
        ->toBe(['Acme Cola item' => acmeBrandId('Acme Snacks'), 'Acme Legacy item' => acmeBrandId('Acme Legacy'), 'Acme Snacks item' => acmeBrandId('Acme Snacks')]);
});

it('B6: offers only brands the member can see that are not archived', function (string $email, array $brands) {
    $user = account($email);

    expect(inTenant('acme', fn (): array => app(BrandAccess::class)->offeredTo($user)->pluck('name')->all()))->toBe($brands);
})->with([
    ['admin.ada@acme.test', ['Acme Cola', 'Acme Snacks']],
    ['multi.max@briefish.test', ['Acme Cola', 'Acme Snacks']],
    ['briefer.bo@acme.test', ['Acme Cola']],
]);

it('B6: still shows an archived brand on an item that has it', function () {
    $items = seedAcmeItems();

    $this->actingAs(account('admin.ada@acme.test'))->get(tenantUrl('acme', '/_test/items/'.$items['Acme Legacy item']))
        ->assertExactJson(['name' => 'Acme Legacy item', 'brand' => 'Acme Legacy']);
});

it('leaves brand-owned queries unfiltered when nobody is logged in, as in a queued job', function () {
    seedAcmeItems();

    expect(inTenant('acme', fn (): int => TestBrandItem::query()->count()))->toBe(3);
});
