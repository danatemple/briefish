<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Impersonation;
use App\Auth\MemberPermissions;
use App\Enums\Permission;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user() === null ? null : [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'isSuperuser' => $request->user()->is_superuser,
                ],
            ],
            // A closure, because this middleware runs before the tenant is made current.
            'tenant' => fn (): ?array => Tenant::current() === null ? null : [
                'name' => Tenant::current()->name,
                'subdomain' => Tenant::current()->subdomain,
            ],
            // Only shows or hides UI (spec R5); every action checks again on the server.
            'permissions' => fn (): array => $request->user() === null ? [] : array_map(
                fn (Permission $permission): string => $permission->value,
                app(MemberPermissions::class)->of($request->user()),
            ),
            // For Stage 2's banner (IM6). The person being impersonated is `auth.user`.
            'impersonation' => fn (): ?array => $this->impersonation($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{impersonatorName: string, endsAt: string|null}|null */
    private function impersonation(Request $request): ?array
    {
        $impersonatorId = $request->hasSession() ? Impersonation::impersonatorId($request->session()) : null;
        $impersonator = $impersonatorId === null ? null : User::query()->find($impersonatorId);

        if ($impersonator === null) {
            return null;
        }

        return [
            'impersonatorName' => $impersonator->name,
            'endsAt' => Impersonation::endsAt($request->session())?->toIso8601String(),
        ];
    }
}
