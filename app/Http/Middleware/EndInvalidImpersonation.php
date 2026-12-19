<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Impersonation;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends an impersonated session that has run past its time limit (IM5) or whose real
 * person's account is gone or closed. The request then carries on logged out, so `auth`
 * sends it to log in.
 */
class EndInvalidImpersonation
{
    public function __construct(private readonly Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $impersonatorId = Impersonation::impersonatorId($session);

        if ($impersonatorId !== null) {
            $endsAt = Impersonation::endsAt($session);
            $impersonator = User::query()->find($impersonatorId);

            if (($endsAt !== null && $endsAt->isPast()) || $impersonator === null || $impersonator->isClosed()) {
                $this->impersonation->end($request);
            }
        }

        return $next($request);
    }
}
