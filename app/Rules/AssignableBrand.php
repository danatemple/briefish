<?php

declare(strict_types=1);

namespace App\Rules;

use App\Brands\BrandAccess;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Spec B5: a brand the user may put an item in. A brand they can't see fails exactly
 * like one that doesn't exist.
 */
final readonly class AssignableBrand implements ValidationRule
{
    public const string MESSAGE = 'Choose one of your brands.';

    public function __construct(private User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! app(BrandAccess::class)->canAssign($this->user, $value)) {
            $fail(self::MESSAGE);
        }
    }
}
