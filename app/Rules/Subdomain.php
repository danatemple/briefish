<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class Subdomain implements ValidationRule
{
    public function __construct(private readonly bool $allowReserved = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[a-z0-9][a-z0-9-]{0,31}[a-z0-9]$/', $value) !== 1) {
            $fail('The subdomain must be 2 to 33 lower-case letters, digits or hyphens, and cannot start or end with a hyphen.');

            return;
        }

        if (! $this->allowReserved && in_array($value, config()->array('tenancy.reserved_subdomains'), true)) {
            $fail("The subdomain {$value} is reserved.");
        }
    }
}
