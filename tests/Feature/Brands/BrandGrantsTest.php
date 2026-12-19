<?php

declare(strict_types=1);

use App\Actions\People\SetBrandGrants;
use App\Exceptions\ActionRefused;
use App\Models\Brand;
use App\Models\Member;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** @return list<string> */
function acmeGrantNames(string $email): array
{
    return inTenant('acme', fn (): array => Member::query()->findOrFail(account($email)->id)
        ->brands()->withoutGlobalScopes()->orderBy('name')->pluck('name')->all());
}

/**
 * @param  list<string>  $brandNames
 * @return array{added: list<string>, removed: list<string>}
 */
function setAcmeGrants(string $email, array $brandNames, string $actor = 'admin.ada@acme.test'): array
{
    return inTenant('acme', fn (): array => app(SetBrandGrants::class)->handle(
        account($actor),
        Member::query()->findOrFail(account($email)->id),
        Brand::query()->withoutGlobalScopes()->whereIn('name', $brandNames)->pluck('id')->all(),
    ));
}

it('B7: replaces the whole set of grants and reports what was added and removed', function () {
    $ids = inTenant('acme', fn () => Brand::query()->withoutGlobalScopes()->pluck('id', 'name'));

    $changes = setAcmeGrants('multi.max@briefish.test', ['Acme Snacks', 'Acme Legacy']);

    expect(acmeGrantNames('multi.max@briefish.test'))->toBe(['Acme Legacy', 'Acme Snacks'])
        ->and($changes)->toBe(['added' => [$ids['Acme Legacy']], 'removed' => [$ids['Acme Cola']]]);
});

it('B7: records who granted each brand', function () {
    setAcmeGrants('creator.cai@acme.test', ['Acme Cola', 'Acme Snacks']);

    $grantedBy = inTenant('acme', fn () => DB::connection('tenant')->table('brand_member')
        ->where('member_id', account('creator.cai@acme.test')->id)
        ->pluck('granted_by', 'brand_id'));

    expect($grantedBy->unique()->values()->all())->toBe([account('admin.ada@acme.test')->id]);
});

it('B7: clears every grant when given an empty set', function () {
    setAcmeGrants('multi.max@briefish.test', []);

    expect(acmeGrantNames('multi.max@briefish.test'))->toBe([]);
});

it('B7: leaves the old set when the change fails part-way', function () {
    DB::listen(function (QueryExecuted $query) {
        if (str_starts_with($query->sql, 'insert into "brand_member"')) {
            throw new RuntimeException('Insert failed.');
        }
    });

    expect(fn () => setAcmeGrants('multi.max@briefish.test', ['Acme Legacy']))->toThrow(RuntimeException::class, 'Insert failed.')
        ->and(acmeGrantNames('multi.max@briefish.test'))->toBe(['Acme Cola', 'Acme Snacks']);
});

it('B7: refuses a brand that does not exist, the same way whatever the id', function (Closure $brandId) {
    inTenant('acme', function () use ($brandId) {
        expect(fn () => app(SetBrandGrants::class)->handle(
            account('admin.ada@acme.test'),
            Member::query()->findOrFail(account('creator.cai@acme.test')->id),
            [$brandId()],
        ))->toThrow(ActionRefused::class, SetBrandGrants::UNKNOWN_BRAND);
    });

    expect(acmeGrantNames('creator.cai@acme.test'))->toBe(['Acme Cola']);
})->with([
    'unknown uuid' => fn (): string => (string) Str::uuid7(),
    'not a uuid' => fn (): string => 'acme-cola',
    'another tenant\'s brand' => fn (): string => inTenant('zenith', fn () => Brand::query()->withoutGlobalScopes()->value('id')),
]);

it('B7: refuses grants for a removed member or a Superuser\'s hidden member', function () {
    inTenant('acme', function () {
        Member::query()->whereKey(account('creator.cai@acme.test')->id)->update(['status' => 'removed']);
        Member::query()->create(['id' => account('super.sam@briefish.test')->id, 'name' => 'Super Sam', 'email' => 'super.sam@briefish.test', 'status' => 'active', 'kind' => 'superuser']);
    });

    foreach (['creator.cai@acme.test', 'super.sam@briefish.test'] as $email) {
        expect(fn () => setAcmeGrants($email, ['Acme Cola']))->toThrow(ActionRefused::class, SetBrandGrants::NOT_GRANTABLE);
    }
});
