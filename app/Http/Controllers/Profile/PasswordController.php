<?php

declare(strict_types=1);

namespace App\Http\Controllers\Profile;

use App\Auth\CompleteLogin;
use App\Auth\Sessions;
use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    public const int FIRST_PASSWORD_MINUTES = 15;

    public function update(Request $request, #[CurrentUser] User $user, Sessions $sessions): RedirectResponse
    {
        $request->validate([
            'current_password' => $user->password === null ? ['prohibited'] : ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($user->password === null && ! $this->loggedInByCodeRecently($request)) {
            throw ValidationException::withMessages([
                'password' => 'To set your first password, log in with a code and set it within '.self::FIRST_PASSWORD_MINUTES.' minutes.',
            ]);
        }

        $user->password = $request->string('password')->toString();
        $user->save();
        $sessions->endOthersFor($user, $request->session()->getId());

        return back()->with('status', 'Your password is changed. You are logged out everywhere else.');
    }

    private function loggedInByCodeRecently(Request $request): bool
    {
        $at = $request->session()->get(CompleteLogin::AT_KEY);

        return $request->session()->get(CompleteLogin::METHOD_KEY) === LoginMethod::Code->value
            && is_int($at)
            && now()->getTimestamp() - $at <= self::FIRST_PASSWORD_MINUTES * 60;
    }
}
