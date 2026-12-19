<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Accounts\RevokeSuperuser;
use App\Exceptions\ActionRefused;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:revoke-superuser {email}')]
#[Description('Remove the Superuser flag from an account')]
class RevokeSuperuserCommand extends Command
{
    public function handle(RevokeSuperuser $revokeSuperuser): int
    {
        $user = User::query()->where('email', User::normaliseEmail($this->argument('email')))->first();

        if ($user === null) {
            $this->components->error('No account has that email address.');

            return self::FAILURE;
        }

        try {
            $revokeSuperuser->handle($user);
        } catch (ActionRefused $refused) {
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$user->email} is no longer a Superuser.");

        return self::SUCCESS;
    }
}
