<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Tenancy\TenantUrl;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TenantChoiceData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $url,
        public bool $isLastUsed,
        public TenantStatus $status,
        public bool $isTemplate,
    ) {}

    public static function fromTenant(Tenant $tenant, ?string $lastTenantId): self
    {
        return new self(
            id: $tenant->id,
            name: $tenant->name,
            url: TenantUrl::home($tenant),
            isLastUsed: $tenant->id === $lastTenantId,
            status: $tenant->status,
            isTemplate: $tenant->is_template,
        );
    }
}
