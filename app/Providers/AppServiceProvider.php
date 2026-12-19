<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Commands\Tenants\FreshTenantsCommand;
use App\Tenancy\NoCurrentTenant;
use App\Tenancy\SqlTenantDatabaseCreator;
use App\Tenancy\SwitchTenantDatabase;
use App\Tenancy\TenantDatabaseCreator;
use App\Tenancy\TenantFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        SwitchTenantDatabase::refuseConnectionsWithoutTenant(config()->string('multitenancy.tenant_database_connection_name'));

        $this->app->bind(TenantDatabaseCreator::class, SqlTenantDatabaseCreator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Storage::extend(TenantFiles::NO_TENANT_DRIVER, fn () => throw new NoCurrentTenant('The tenant disk was used while no tenant is current.'));
        $this->configureDevServer();
    }

    protected function configureDevServer(): void
    {
        $port = parse_url(config()->string('app.url'), PHP_URL_PORT) ?? 8000;

        // *.localhost resolves to ::1 only on some machines, so listen on IPv6 as well as IPv4.
        DevCommands::artisan("serve --host=[::] --port={$port}", 'server');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );
        FreshTenantsCommand::prohibit(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
