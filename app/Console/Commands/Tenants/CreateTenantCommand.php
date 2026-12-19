<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\CreateTenant;
use App\Exceptions\ActionRefused;
use App\Jobs\ProvisionTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('tenant:create {subdomain} {name} {--demo : Mark the tenant as a demo tenant}')]
#[Description('Create a tenant and queue its provisioning')]
class CreateTenantCommand extends Command
{
    public function handle(CreateTenant $createTenant): int
    {
        try {
            $tenant = $createTenant->handle($this->argument('subdomain'), $this->argument('name'), (bool) $this->option('demo'));
        } catch (ValidationException $invalid) {
            foreach ($invalid->validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        } catch (ActionRefused $refused) {
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        ProvisionTenant::dispatch($tenant);

        $this->components->info("{$tenant->subdomain} is created and queued for provisioning.");

        return self::SUCCESS;
    }
}
