<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Accounts\CreateSuperuser;
use App\Exceptions\ActionRefused;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:create-superuser {email} {name}')]
#[Description('Create a Superuser account, or make an account with no tenant memberships a Superuser')]
class CreateSuperuserCommand extends Command
{
    public function handle(CreateSuperuser $createSuperuser): int
    {
        try {
            $user = $createSuperuser->handle($this->argument('email'), $this->argument('name'));
        } catch (ActionRefused $refused) {
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$user->email} is now a Superuser.");

        return self::SUCCESS;
    }
}
