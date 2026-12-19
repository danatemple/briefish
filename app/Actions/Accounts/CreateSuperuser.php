<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Exceptions\ActionRefused;
use App\Models\User;

final class CreateSuperuser
{
    public function handle(string $email, string $name): User
    {
        $user = User::query()->where('email', User::normaliseEmail($email))->first();

        if ($user === null) {
            $user = new User(['email' => $email, 'name' => $name]);
        } elseif ($user->is_superuser) {
            throw new ActionRefused("{$user->email} is already a Superuser.");
        } elseif ($user->memberships()->exists()) {
            throw new ActionRefused("{$user->email} is a member of a tenant. A Superuser can't also be a member.");
        }

        $user->is_superuser = true;
        $user->save();

        return $user;
    }
}
