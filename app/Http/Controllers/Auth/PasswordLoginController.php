<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Auth\CompleteLogin;
use App\Auth\LoginDestination;
use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class PasswordLoginController extends Controller
{
    public const string FAILED = 'Wrong email or password.';

    public function store(Request $request, CompleteLogin $completeLogin, LoginDestination $destination): Response
    {
        $email = LoginController::validatedEmail($request);
        $request->validate(['password' => ['required', 'string']]);

        $user = User::query()->where('email', $email)->first();
        $password = $request->string('password')->toString();

        // Hashing against a dummy when there is no usable password keeps the response
        // time the same, so timing doesn't reveal which addresses have accounts.
        $hash = $user?->password !== null && ! $user->isClosed() ? $user->password : self::dummyHash();

        if (! Hash::check($password, $hash) || $user === null || $user->password === null || $user->isClosed()) {
            throw ValidationException::withMessages(['email' => self::FAILED]);
        }

        $completeLogin->handle($request, $user, LoginMethod::Password);

        return $destination->redirect($request);
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('not-a-real-password');
    }
}
