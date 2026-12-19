<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\PurgeTenant;
use App\Exceptions\ActionRefused;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tenant:purge {subdomain}')]
#[Description('Permanently remove a deleted tenant: its database, files and memberships')]
class PurgeTenantCommand extends Command
{
    use FindsTenant;

    public function handle(PurgeTenant $purgeTenant): int
    {
        $tenant = $this->findTenant(withTrashed: true);

        if ($tenant === null) {
            return self::FAILURE;
        }

        $this->components->warn("This permanently removes {$tenant->name}: its database ({$tenant->database}), its files and its memberships.");

        if ($this->ask('Type the subdomain again to purge it') !== $tenant->subdomain) {
            $this->components->error('The subdomain did not match. Nothing was purged.');

            return self::FAILURE;
        }

        try {
            $purgeTenant->handle($tenant);
        } catch (ActionRefused $refused) {
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$tenant->subdomain} is purged.");

        return self::SUCCESS;
    }
}
