<?php

declare(strict_types=1);

namespace App\Tenancy\Provisioning;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;

/**
 * Copies the template tenant's rows, keeping their ids so references between copied
 * rows still hold. Rows already copied are skipped, so a re-run doesn't duplicate them.
 */
final class CopyTemplateDefaults implements ProvisioningStep
{
    public function run(Tenant $tenant): void
    {
        if ($tenant->is_template) {
            return;
        }

        $template = Tenant::query()->where('is_template', true)->first();

        if ($template === null || $template->status !== TenantStatus::Active) {
            throw new RuntimeException('The template tenant must exist and be active before other tenants can be provisioned.');
        }

        /** @var list<string> $tables */
        $tables = config()->array('tenancy.template_tables');

        foreach ($tables as $table) {
            $rows = $template->execute(fn (): array => array_map(
                fn (stdClass $row): array => (array) $row,
                DB::connection('tenant')->table($table)->orderBy('id')->get()->all(),
            ));

            $tenant->execute(function () use ($table, $rows): void {
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::connection('tenant')->table($table)->insertOrIgnore($chunk);
                }
            });
        }
    }
}
