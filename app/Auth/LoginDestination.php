<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where to go after login: the page first asked for, if it is on the apex or a tenant
 * domain, otherwise the tenant picker. Anything else could send a fresh login to
 * another site.
 */
final class LoginDestination
{
    public function redirect(Request $request): RedirectResponse
    {
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && $this->isOurs($intended)) {
            return redirect()->to($intended);
        }

        return redirect()->route('tenants.index');
    }

    public function isOurs(string $url): bool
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
            && ($host === $apex || preg_match('/^[a-z0-9-]+\.'.preg_quote($apex, '/').'$/', $host) === 1);
    }
}
