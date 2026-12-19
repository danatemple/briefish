<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Enums\Role;
use Closure;
use Illuminate\Validation\Rule;

/** What a Tenant Admin sets on a person when adding or editing them (spec P2–P6). */
final readonly class PersonDetails
{
    public const string FREELANCER_ONLY_CREATOR = 'Only Creators can be freelancers.';

    /** @param list<string> $brandIds */
    public function __construct(
        public Role $role,
        public array $brandIds = [],
        public ?string $capacityHours = null,
        public ?string $startOn = null,
        public bool $isFreelancer = false,
    ) {}

    /** @return array<string, list<mixed>> */
    public static function rules(mixed $role): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)],
            'brands' => ['present', 'array'],
            'brands.*' => ['string', 'distinct'],
            'capacity_hours' => ['nullable', 'numeric', 'between:0,24', 'decimal:0,2'],
            'start_on' => ['nullable', 'date_format:Y-m-d'],
            'is_freelancer' => ['boolean', function (string $attribute, mixed $value, Closure $fail) use ($role): void {
                if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && $role !== Role::Creator->value) {
                    $fail(self::FREELANCER_ONLY_CREATOR);
                }
            }],
        ];
    }

    /** @param array<string, mixed> $validated */
    public static function fromValidated(array $validated): self
    {
        $brands = $validated['brands'] ?? [];
        $brandIds = is_array($brands) ? array_values(array_filter($brands, is_string(...))) : [];
        $capacity = $validated['capacity_hours'] ?? null;
        $startOn = $validated['start_on'] ?? null;

        return new self(
            role: Role::from(is_string($validated['role']) ? $validated['role'] : ''),
            brandIds: $brandIds,
            capacityHours: is_numeric($capacity) ? (string) $capacity : null,
            startOn: is_string($startOn) ? $startOn : null,
            isFreelancer: filter_var($validated['is_freelancer'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }
}
