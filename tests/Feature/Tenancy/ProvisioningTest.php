<?php

declare(strict_types=1);

use App\Enums\TenantStatus;
use App\Jobs\ProvisionTenant;
use App\Models\Tenant;
use App\Tenancy\Provisioning\CopyTemplateDefaults;
use App\Tenancy\Provisioning\ProvisioningStep;
use App\Tenancy\Provisioning\TenantProvisioner;
use App\Tenancy\TenantDatabaseCreator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TestDatabases;

function tenantHasTable(string $subdomain, string $table): bool
{
    return inTenant($subdomain, fn (): bool => Schema::connection('tenant')->hasTable($table));
}

it('T3: creates the tenant as provisioning and queues its provisioning', function () {
    Queue::fake();

    $this->artisan('tenant:create', ['subdomain' => 'beta', 'name' => 'Beta Ltd', '--demo' => true])->assertSuccessful();

    $beta = tenant('beta');
    expect($beta)
        ->status->toBe(TenantStatus::Provisioning)
        ->name->toBe('Beta Ltd')
        ->is_demo->toBeTrue()
        ->database->toBe(TestDatabases::tenantDatabase('beta'));
    Queue::assertPushed(ProvisionTenant::class, fn (ProvisionTenant $job): bool => $job->tenant->is($beta));
});

it('T4: provisions a tenant from clean: database, migrations, template defaults, active', function () {
    $this->artisan('tenant:create', ['subdomain' => 'beta', 'name' => 'Beta'])->assertSuccessful();

    $beta = tenant('beta');
    expect($beta->status)->toBe(TenantStatus::Active)
        ->and($beta->provisioned_at)->not->toBeNull()
        ->and(tenantHasTable('beta', 'members'))->toBeTrue();
});

it('T4: leaves the tenant failed with the error when a step fails, and a re-run completes it', function (string $step) {
    Exceptions::fake();
    app()->bind($step, fn (): ProvisioningStep => new class implements ProvisioningStep
    {
        public function run(Tenant $tenant): void
        {
            throw new RuntimeException('The step broke');
        }
    });

    $this->artisan('tenant:create', ['subdomain' => 'beta', 'name' => 'Beta']);

    expect(tenant('beta'))
        ->status->toBe(TenantStatus::Failed)
        ->provisioning_error->toBe('The step broke');
    Exceptions::assertReported(RuntimeException::class);

    app()->offsetUnset($step);

    $this->artisan('tenant:provision', ['subdomain' => 'beta'])->assertSuccessful();

    expect(tenant('beta'))
        ->status->toBe(TenantStatus::Active)
        ->provisioning_error->toBeNull()
        ->and(tenantHasTable('beta', 'members'))->toBeTrue();
})->with(TenantProvisioner::STEPS);

it('T5: refuses to re-provision an active tenant', function () {
    $this->artisan('tenant:provision', ['subdomain' => 'acme'])
        ->expectsOutputToContain('already provisioned')
        ->assertFailed();
});

it('T6: has one template tenant, created under a reserved subdomain', function () {
    expect(tenant('template'))
        ->is_template->toBeTrue()
        ->status->toBe(TenantStatus::Active);

    $this->artisan('tenant:create-template')
        ->expectsOutputToContain('already exists')
        ->assertFailed();
});

it('T7: copies the template rows with their ids, so references between them hold', function () {
    config(['tenancy.template_tables' => ['test_widgets', 'test_widget_parts']]);
    $widgetId = fake()->uuid();
    $partId = fake()->uuid();
    inTenant('template', function () use ($widgetId, $partId): void {
        DB::connection('tenant')->table('test_widgets')->insert(['id' => $widgetId, 'name' => 'Default widget']);
        DB::connection('tenant')->table('test_widget_parts')->insert(['id' => $partId, 'test_widget_id' => $widgetId, 'name' => 'Default part']);
    });

    $this->artisan('tenant:create', ['subdomain' => 'beta', 'name' => 'Beta'])->assertSuccessful();
    app(CopyTemplateDefaults::class)->run(tenant('beta'));

    inTenant('beta', function () use ($widgetId, $partId): void {
        expect(DB::connection('tenant')->table('test_widgets')->pluck('name', 'id')->all())->toBe([$widgetId => 'Default widget'])
            ->and(DB::connection('tenant')->table('test_widget_parts')->pluck('test_widget_id', 'id')->all())->toBe([$partId => $widgetId]);
    });
});

it('fails provisioning while the template tenant is missing', function () {
    Exceptions::fake();
    tenant('template')->delete();

    $this->artisan('tenant:create', ['subdomain' => 'beta', 'name' => 'Beta']);

    expect(tenant('beta'))
        ->status->toBe(TenantStatus::Failed)
        ->provisioning_error->toContain('template tenant must exist');
});

it('T1: refuses a subdomain that is malformed or reserved', function (string $subdomain, string $message) {
    Queue::fake();

    $this->artisan('tenant:create', ['subdomain' => $subdomain, 'name' => 'Nope'])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(Tenant::query()->where('name', 'Nope')->exists())->toBeFalse();
})->with([
    'one character' => ['a', '2 to 33'],
    '34 characters' => [str_repeat('a', 34), '2 to 33'],
    'leading hyphen' => ['-beta', '2 to 33'],
    'trailing hyphen' => ['beta-', '2 to 33'],
    'underscore' => ['be_ta', '2 to 33'],
    'space' => ['be ta', '2 to 33'],
    'accent' => ['bêta', '2 to 33'],
    ...collect(['www', 'app', 'api', 'admin', 'mail', 'static', 'assets', 'system', 'template'])
        ->mapWithKeys(fn (string $reserved): array => [$reserved => [$reserved, 'reserved']])
        ->all(),
]);

it('T1: accepts a well-formed subdomain, lower-casing it', function (string $subdomain, string $stored) {
    Queue::fake();

    $this->artisan('tenant:create', ['subdomain' => $subdomain, 'name' => 'Fine'])->assertSuccessful();

    expect(Tenant::query()->where('name', 'Fine')->value('subdomain'))->toBe($stored);
})->with([
    'two characters' => ['ab', 'ab'],
    '33 characters' => [str_repeat('a', 33), str_repeat('a', 33)],
    'hyphen and digits' => ['my-agency-9', 'my-agency-9'],
    'upper case' => [' NewCo ', 'newco'],
]);

it('refuses a subdomain in use, including by a deleted tenant', function () {
    Queue::fake();
    tenant('zenith')->delete();

    $this->artisan('tenant:create', ['subdomain' => 'zenith', 'name' => 'Zenith Again'])
        ->expectsOutputToContain('already been taken')
        ->assertFailed();
});

it('refuses a subdomain whose database already exists, so old rows never reach a new tenant', function () {
    Queue::fake();
    app(TenantDatabaseCreator::class)->create(TestDatabases::tenantDatabase('beta'));

    $this->artisan('tenant:create', ['subdomain' => 'beta', 'name' => 'Beta'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(Tenant::query()->where('subdomain', 'beta')->exists())->toBeFalse();
});
