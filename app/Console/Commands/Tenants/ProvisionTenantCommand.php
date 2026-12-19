<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenants;

use App\Exceptions\ActionRefused;
use App\Tenancy\Provisioning\TenantProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tenant:provision {subdomain}')]
#[Description('Run provisioning again for a tenant that failed or never finished')]
class ProvisionTenantCommand extends Command
{
    use FindsTenant;
    use ReportsProvisioning;

    public function handle(TenantProvisioner $provisioner): int
    {
        $tenant = $this->findTenant();

        if ($tenant === null) {
            return self::FAILURE;
        }

        try {
            $provisioner->provision($tenant);
        } catch (ActionRefused $refused) {
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        return $this->reportProvisioning($tenant);
    }
}
