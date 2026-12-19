<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Spec X4: the account's own profile, on the apex domain. */
#[TypeScript]
final class ProfileData extends Data
{
    public function __construct(
        public string $name,
        public string $email,
        public bool $emailDigest,
        public bool $hasPassword,
        public ?CarbonImmutable $lastLoginAt,
    ) {}
}
