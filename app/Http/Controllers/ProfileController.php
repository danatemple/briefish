<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Accounts\RenameAccount;
use App\Data\ProfileData;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Spec X4. Email changes aren't in v1. */
class ProfileController extends Controller
{
    public function show(#[CurrentUser] User $user): Response
    {
        return Inertia::render('profile/edit', [
            'profile' => new ProfileData(
                name: $user->name,
                email: $user->email,
                emailDigest: $user->email_digest,
                hasPassword: $user->password !== null,
                lastLoginAt: $user->last_login_at,
            ),
        ]);
    }

    public function update(Request $request, #[CurrentUser] User $user, RenameAccount $rename): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email_digest' => ['required', 'boolean'],
        ]);

        $user->email_digest = $request->boolean('email_digest');
        $user->save();
        $rename->handle($user, $request->string('name')->toString());

        return to_route('profile.show');
    }
}
