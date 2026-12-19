<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Impersonation;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\RecordTenantEntry;
use App\Tenancy\TenantAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes the tenant named by the request's host current, for a logged-in user who may
 * enter it. The host is the only input: nothing else in the request can choose the
 * tenant. Every refusal is the same 404, so nobody learns which tenants exist.
 */
class EnterTenant
{
    public function __construct(
        private readonly TenantAccess $access,
        private readonly RecordTenantEntry $recordEntry,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $subdomain = $route?->parameter('tenant');
        $route?->forgetParameter('tenant');
        $user = $request->user();

        $tenant = is_string($subdomain) ? Tenant::query()->where('subdomain', $subdomain)->first() : null;

        if (! $user instanceof User || $tenant === null || ! $this->access->enterable($user)->whereKey($tenant->id)->exists()) {
            abort(404);
        }

        $impersonatedIn = Impersonation::tenantId($request->session());

        if ($impersonatedIn !== null && $impersonatedIn !== $tenant->id) {
            abort(404);
        }

        $tenant->makeCurrent();

        try {
            if (! $user->is_superuser && ! $this->access->memberIsPresent($user)) {
                abort(404);
            }

            URL::defaults(['tenant' => $tenant->subdomain]);
            $this->recordEntry->handle($request, $user, $tenant);

            return $next($request);
        } finally {
            Tenant::forgetCurrent();
        }
    }
}
