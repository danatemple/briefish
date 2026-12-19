<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Spec IM4: an impersonated session can't act for the real account (invitations, password,
 * preferences) or start another impersonation.
 */
class RefuseWhileImpersonating
{
    public const string MESSAGE = 'You can\'t do that while impersonating someone.';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && Impersonation::isActive($request->session())) {
            abort(403, self::MESSAGE);
        }

        return $next($request);
    }
}
