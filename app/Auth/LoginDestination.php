<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantUrl;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where to go after login: the page first asked for, if it is on the apex or on a tenant
 * domain the user may enter, otherwise the tenant picker. Anything else could send a
 * fresh login to another site.
 */
final class LoginDestination
{
    public function __construct(private readonly TenantAccess $access) {}

    public function redirect(Request $request): Response
    {
        $intended = $request->session()->pull('url.intended');
        $user = $request->user();

        if (is_string($intended) && $user instanceof User && $this->isOurs($intended) && $this->mayEnterHostOf($intended, $user)) {
            return Inertia::location($intended);
        }

        return redirect()->route('tenants.index');
    }

    private function mayEnterHostOf(string $url, User $user): bool
    {
        $subdomain = TenantUrl::subdomainOf((string) parse_url($url, PHP_URL_HOST));

        if ($subdomain === null) {
            return true;
        }

        $tenant = Tenant::query()->where('subdomain', $subdomain)->first();

        return $tenant !== null && $this->access->mayEnter($user, $tenant);
    }

    private function isOurs(string $url): bool
    {
        if (preg_match('/[\\\\\x00-\x1f\s]/', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (! isset($parts['host'])) {
            return ! isset($parts['scheme']) && str_starts_with($url, '/') && ! str_starts_with($url, '//');
        }

        $app = parse_url(config()->string('app.url'));
        $apex = config()->string('tenancy.apex_domain');
        $host = strtolower($parts['host']);

        return in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && ($parts['port'] ?? null) === ($app['port'] ?? null)
            && ($host === $apex || TenantUrl::subdomainOf($host) !== null);
    }
}
