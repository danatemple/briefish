<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\MemberPermissions;
use App\Console\Commands\Tenants\FreshTenantsCommand;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\User;
use App\Tenancy\NoCurrentTenant;
use App\Tenancy\SqlTenantDatabaseCreator;
use App\Tenancy\SwitchTenantDatabase;
use App\Tenancy\TenantDatabaseCreator;
use App\Tenancy\TenantFiles;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->app->scoped(MemberPermissions::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Storage::extend(TenantFiles::NO_TENANT_DRIVER, fn () => throw new NoCurrentTenant('The tenant disk was used while no tenant is current.'));
        $this->configureDevServer();
        $this->configureRateLimits();
        $this->configurePermissions();
    }

    /**
     * Permission checks are answered from the current tenant's member (spec R3). Abilities
     * that aren't permissions fall through to policies.
     */
    protected function configurePermissions(): void
    {
        Relation::morphMap(['member' => Member::class]);

        Gate::before(function (User $user, string $ability): ?bool {
            $permission = Permission::tryFrom($ability);

            return $permission === null ? null : app(MemberPermissions::class)->has($user, $permission);
        });
    }

    /**
     * Keys include the email where the limit is per address, so one address hitting a
     * limit never blocks another. Limits sharing a route need distinct keys.
     */
    protected function configureRateLimits(): void
    {
        $email = fn (Request $request): string => User::normaliseEmail($request->string('email')->toString());

        RateLimiter::for('login-code-send', fn (Request $request): array => [
            Limit::perMinute(1)->by('login-code-minute:'.$email($request)),
            Limit::perHour(5)->by('login-code-hour:'.$email($request)),
        ]);
        RateLimiter::for('password-reset-send', fn (Request $request): array => [
            Limit::perMinute(1)->by('reset-code-minute:'.$email($request)),
            Limit::perHour(5)->by('reset-code-hour:'.$email($request)),
        ]);
        RateLimiter::for('code-check', fn (Request $request): Limit => Limit::perMinute(10)->by('code-check:'.$request->ip()));
        RateLimiter::for('impersonation-link', fn (Request $request): Limit => Limit::perMinute(20)->by('impersonation-link:'.$request->ip()));
        RateLimiter::for('login-password', fn (Request $request): Limit => Limit::perMinute(5)->by('login-password:'.$email($request).'|'.$request->ip()));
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

        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(10)->uncompromised()
            : Password::min(10),
        );
    }
}
