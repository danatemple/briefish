<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Brand;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class BrandData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $colour,
        public bool $isArchived,
    ) {}

    public static function fromBrand(Brand $brand): self
    {
        return new self(
            id: $brand->id,
            name: $brand->name,
            colour: $brand->colour,
            isArchived: $brand->isArchived(),
        );
    }
}
