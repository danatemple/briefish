<?php

declare(strict_types=1);

namespace App\Auth;

use App\Enums\LoginMethod;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class CompleteLogin
{
    public const string METHOD_KEY = 'login.method';

    public const string AT_KEY = 'login.at';

    public function handle(Request $request, User $user, LoginMethod $method): void
    {
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget('login.email');
        $request->session()->put([self::METHOD_KEY => $method->value, self::AT_KEY => now()->getTimestamp()]);

        $user->forceFill(['last_login_at' => now()])->save();
        $user->loginEvents()->create([
            'method' => $method,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
