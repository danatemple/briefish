<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Auth\AccountAccess;
use App\Auth\LoginCodes;
use App\Auth\Sessions;
use App\Enums\AuthCodePurpose;
use App\Http\Controllers\Controller;
use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public const string RESET = 'Your password is changed. Log in with your new password.';

    public function forgot(Request $request, AccountAccess $access, LoginCodes $codes): RedirectResponse
    {
        $email = LoginController::validatedEmail($request);
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $access->hasAccess($user)) {
            $code = $codes->issue($email, AuthCodePurpose::PasswordReset);
            Mail::to($email)->queue(new LoginCodeMail($code, AuthCodePurpose::PasswordReset));
        }

        $request->session()->put(LoginController::EMAIL_KEY, $email);

        return redirect()->route('login')->with('status', CodeLoginController::SENT);
    }

    /** Sets the password and ends every session of the account, without logging anyone in. */
    public function reset(Request $request, LoginCodes $codes, Sessions $sessions): RedirectResponse
    {
        $email = LoginController::validatedEmail($request);
        $request->validate([
            'code' => ['required', 'string'],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->isClosed() || ! $codes->consume($email, AuthCodePurpose::PasswordReset, $request->string('code')->trim()->toString())) {
            throw ValidationException::withMessages(['code' => CodeLoginController::WRONG_CODE]);
        }

        $user->password = $request->string('password')->toString();
        $user->save();
        $sessions->endAllFor($user);

        if (Auth::guard('web')->id() === $user->id) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }

        return redirect()->route('login')->with('status', self::RESET);
    }
}
