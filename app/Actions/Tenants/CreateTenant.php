<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Exceptions\ActionRefused;
use App\Models\Tenant;
use App\Rules\Subdomain;
use App\Tenancy\TenantDatabaseCreator;
use App\Tenancy\TenantDatabaseName;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Registers a tenant as provisioning. The caller provisions it, usually by dispatching
 * ProvisionTenant.
 */
final class CreateTenant
{
    public function __construct(private readonly TenantDatabaseCreator $databases) {}

    public function handle(string $subdomain, string $name, bool $demo = false): Tenant
    {
        return $this->register(Str::lower(trim($subdomain)), $name, template: false, demo: $demo);
    }

    public function template(string $name = 'Template'): Tenant
    {
        if (Tenant::withTrashed()->where('is_template', true)->exists()) {
            throw new ActionRefused('The template tenant already exists.');
        }

        return $this->register('template', $name, template: true, demo: false);
    }

    private function register(string $subdomain, string $name, bool $template, bool $demo): Tenant
    {
        Validator::make(['subdomain' => $subdomain, 'name' => $name], [
            'subdomain' => ['required', new Subdomain(allowReserved: $template), Rule::unique(Tenant::class)],
            'name' => ['required', 'string', 'max:100'],
        ])->validate();

        $database = TenantDatabaseName::for($subdomain);

        // A database left behind under this name would hand its old rows to the new tenant.
        if ($this->databases->exists($database)) {
            throw new ActionRefused("A database named {$database} already exists. Remove it before creating this tenant.");
        }

        return Tenant::query()->create([
            'name' => $name,
            'subdomain' => $subdomain,
            'database' => $database,
            'status' => TenantStatus::Provisioning,
            'is_template' => $template,
            'is_demo' => $demo,
        ]);
    }
}
