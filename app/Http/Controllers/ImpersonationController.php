<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Impersonation;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantUrl;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Spec IM2–IM5. */
class ImpersonationController extends Controller
{
    /** IM2: called from the People page; the link is shown to the admin to open. */
    public function issue(#[CurrentUser] User $actor, Member $member, Impersonation $impersonation): JsonResponse
    {
        $token = $impersonation->issue($actor, User::query()->findOrFail($member->id), Tenant::currentOrFail());

        return response()->json([
            'url' => route('impersonation.show', ['token' => $token]),
            'expiresAt' => now()->addMinutes(Impersonation::LINK_MINUTES)->toIso8601String(),
        ]);
    }

    /** IM3: only shows what will happen, so a link preview or scanner uses nothing up. */
    public function show(#[CurrentUser] User $actor, string $token, Impersonation $impersonation): Response
    {
        $record = $impersonation->usable($token, $actor) ?? abort(404);

        return Inertia::render('impersonation/confirm', [
            'token' => $token,
            'targetName' => $record->target->name,
            'tenantName' => $record->tenant->name,
            'expiresAt' => $record->expires_at->toIso8601String(),
        ]);
    }

    public function start(Request $request, #[CurrentUser] User $actor, string $token, Impersonation $impersonation): HttpResponse
    {
        $record = $impersonation->usable($token, $actor) ?? abort(404);
        $tenant = $impersonation->start($request, $record, $actor) ?? abort(404);

        return Inertia::location(TenantUrl::home($tenant));
    }

    public function end(Request $request, Impersonation $impersonation): RedirectResponse
    {
        abort_unless(Impersonation::isActive($request->session()), 404);

        $impersonation->end($request);

        return redirect()->route('login');
    }
}
