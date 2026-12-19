<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Role;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The short profile any member may read (P8). */
#[TypeScript]
final class PersonSummaryData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?Role $role,
    ) {}
}
