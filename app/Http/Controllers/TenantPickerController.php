<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Impersonation;
use App\Data\PendingInvitationData;
use App\Data\TenantChoiceData;
use App\Enums\MembershipStatus;
use App\Enums\TenantStatus;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantUrl;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class TenantPickerController extends Controller
{
    /**
     * A person with exactly one tenant to enter and nothing to answer goes straight in.
     * Superusers always choose.
     */
    public function index(Request $request, #[CurrentUser] User $user, TenantAccess $access): InertiaResponse|Response
    {
        $impersonatedIn = Impersonation::tenantId($request->session());

        // An impersonated session belongs to one tenant (IM4).
        if ($impersonatedIn !== null) {
            return Inertia::location(TenantUrl::home(Tenant::query()->findOrFail($impersonatedIn)));
        }

        $tenants = $access->enterable($user)->orderByDesc('is_template')->orderBy('name')->get();
        $invitations = $user->is_superuser ? collect() : $user->memberships()
            ->where('status', MembershipStatus::Pending)
            ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('status', TenantStatus::Active)->where('is_template', false))
            ->with('tenant')
            ->get();

        if (! $user->is_superuser && $tenants->count() === 1 && $invitations->isEmpty()) {
            return Inertia::location(TenantUrl::home($tenants->sole()));
        }

        return Inertia::render('tenants/index', [
            'tenants' => $tenants->map(fn (Tenant $tenant): TenantChoiceData => TenantChoiceData::fromTenant($tenant, $user->last_tenant_id))->all(),
            'invitations' => $invitations->map(fn (Membership $membership): PendingInvitationData => new PendingInvitationData(
                membershipId: $membership->id,
                tenantName: $membership->tenant->name,
            ))->all(),
        ]);
    }
}
