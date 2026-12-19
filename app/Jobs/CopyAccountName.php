<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Member;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Spec X5: copies an account's name to its member row in the tenant the job was
 * dispatched in. It reads the name when it runs, so jobs that run out of order still
 * leave the latest name.
 */
class CopyAccountName implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $userId) {}

    public function handle(): void
    {
        $name = User::query()->whereKey($this->userId)->value('name');

        if (is_string($name)) {
            Member::query()->whereKey($this->userId)->update(['name' => $name]);
        }
    }
}
