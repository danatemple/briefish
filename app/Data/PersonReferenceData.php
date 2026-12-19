<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A person named on an item (P10). Someone removed keeps their name, marked as former;
 * an id with no member row at all shows only the "no longer here" label.
 */
#[TypeScript]
final class PersonReferenceData extends Data
{
    public const string NO_LONGER_HERE = 'No longer in this workspace';

    public function __construct(
        public string $id,
        public string $name,
        public bool $isFormer,
    ) {}
}
