<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Auth\LoginDestination;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class LoginController extends Controller
{
    public const string EMAIL_KEY = 'login.email';

    public function show(Request $request, LoginDestination $destination): InertiaResponse|Response
    {
        if ($request->user() !== null) {
            return $destination->redirect($request);
        }

        return Inertia::render('auth/login', [
            // The invitation email links here with the address filled in (I1).
            'email' => $request->session()->get(self::EMAIL_KEY) ?? (is_string($request->query('email')) ? User::normaliseEmail($request->query('email')) : null),
            'status' => $request->session()->get('status'),
        ]);
    }

    /** Step one takes only the email, and answers the same whatever the address. */
    public function email(Request $request): RedirectResponse
    {
        $request->session()->put(self::EMAIL_KEY, self::validatedEmail($request));

        return redirect()->route('login');
    }

    public static function validatedEmail(Request $request): string
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        return User::normaliseEmail($request->string('email')->toString());
    }
}
