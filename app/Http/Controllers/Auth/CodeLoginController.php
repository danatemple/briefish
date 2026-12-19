<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Auth\AccountAccess;
use App\Auth\CompleteLogin;
use App\Auth\DomainSignup;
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

    public function send(Request $request, AccountAccess $access, LoginCodes $codes, DomainSignup $signup): RedirectResponse
    {
        $email = LoginController::validatedEmail($request);
        $user = User::query()->where('email', $email)->first();
        $purpose = match (true) {
            $user !== null => $access->hasAccess($user) ? AuthCodePurpose::Login : null,
            default => $signup->tenantFor($email) !== null ? AuthCodePurpose::Signup : null,
        };

        if ($purpose !== null) {
            Mail::to($email)->queue(new LoginCodeMail($codes->issue($email, $purpose), $purpose));
        }

        $request->session()->put(LoginController::EMAIL_KEY, $email);

        return redirect()->route('login')->with('status', self::SENT);
    }

    /** A code for an address with no account signs it up, if its domain still allows that. */
    public function store(Request $request, LoginCodes $codes, CompleteLogin $completeLogin, LoginDestination $destination, DomainSignup $signup): Response
    {
        $email = LoginController::validatedEmail($request);
        $request->validate(['code' => ['required', 'string']]);
        $code = $request->string('code')->trim()->toString();

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $tenant = $signup->tenantFor($email);
            $user = $tenant !== null && $codes->consume($email, AuthCodePurpose::Signup, $code) ? $signup->signUp($email, $tenant) : null;
        } elseif ($user->isClosed() || ! $codes->consume($email, AuthCodePurpose::Login, $code)) {
            $user = null;
        }

        if ($user === null) {
            throw ValidationException::withMessages(['code' => self::WRONG_CODE]);
        }

        $completeLogin->handle($request, $user, LoginMethod::Code);

        return $destination->redirect($request);
    }
}
