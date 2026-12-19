<?php

declare(strict_types=1);

namespace Tests\Fixtures\Jobs;

use App\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecordTenant implements ShouldQueue
{
    use Queueable;

    /** @var list<string|null> */
    public static array $seen = [];

    public function handle(): void
    {
        self::$seen[] = Tenant::current()?->subdomain;
    }
}
