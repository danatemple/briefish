<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Http\JsonResponse;

final class SessionEnded
{
    public static function response(): JsonResponse
    {
        return response()->json(['message' => 'Your session has ended. Log in again to carry on.'], 401);
    }
}
