<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Actions\Tenants\CreateTenant;
use App\Exceptions\ActionRefused;
use App\Tenancy\Provisioning\TenantProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tenant:create-template {name=Template}')]
#[Description('Create and provision the template tenant, whose defaults new tenants copy')]
class CreateTemplateTenantCommand extends Command
{
    use ReportsProvisioning;

    public function handle(CreateTenant $createTenant, TenantProvisioner $provisioner): int
    {
        try {
            $tenant = $createTenant->template($this->argument('name'));
        } catch (ActionRefused $refused) {
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        $provisioner->provision($tenant);

        return $this->reportProvisioning($tenant);
    }
}
