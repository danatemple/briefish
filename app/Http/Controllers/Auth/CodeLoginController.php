<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Auth\AccountAccess;
use App\Auth\CompleteLogin;
use App\Auth\LoginCodes;
use App\Auth\LoginDestination;
use App\Enums\AuthCodePurpose;
use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Mail\LoginCodeMail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CodeLoginController extends Controller
{
    public const string SENT = 'If this address has access, we\'ve sent a code. It works for 15 minutes.';

    public const string WRONG_CODE = 'That code is wrong or has expired.';

    public function send(Request $request, AccountAccess $access, LoginCodes $codes): RedirectResponse
    {
        $email = LoginController::validatedEmail($request);
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $access->hasAccess($user)) {
            Mail::to($email)->queue(new LoginCodeMail($codes->issue($email, AuthCodePurpose::Login), AuthCodePurpose::Login));
        }

        $request->session()->put(LoginController::EMAIL_KEY, $email);

        return redirect()->route('login')->with('status', self::SENT);
    }

    public function store(Request $request, LoginCodes $codes, CompleteLogin $completeLogin, LoginDestination $destination): Response
    {
        $email = LoginController::validatedEmail($request);
        $request->validate(['code' => ['required', 'string']]);

        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->isClosed() || ! $codes->consume($email, AuthCodePurpose::Login, $request->string('code')->trim()->toString())) {
            throw ValidationException::withMessages(['code' => self::WRONG_CODE]);
        }

        $completeLogin->handle($request, $user, LoginMethod::Code);

        return $destination->redirect($request);
    }
}
