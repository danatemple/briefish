<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Exceptions\ActionRefused;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Shared shape of the lifecycle commands: find the tenant, apply one change, report it.
 */
abstract class ChangeTenantCommand extends Command
{
    use FindsTenant;

    protected bool $findsDeletedTenants = false;

    abstract protected function change(Tenant $tenant): string;

    public function handle(): int
    {
        $tenant = $this->findTenant($this->findsDeletedTenants);

        if ($tenant === null) {
            return self::FAILURE;
        }

        try {
            $this->components->info($this->change($tenant));
        } catch (ValidationException $invalid) {
            foreach ($invalid->validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        } catch (ActionRefused $refused) {
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
