<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\Brand;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A row in the People list (P1), and the full profile (P8, X6). */
#[TypeScript]
final class PersonData extends Data
{
    /** @param list<BrandData> $brands */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public ?Role $role,
        public MemberStatus $status,
        public bool $isFreelancer,
        public ?string $capacityHours,
        public ?string $startOn,
        public array $brands,
        public ?CarbonImmutable $memberSince,
        public ?CarbonImmutable $lastLoginAt,
    ) {}

    /** Needs the member's tenant to be current, and their brands loaded. */
    public static function fromMember(Member $member, ?CarbonImmutable $lastLoginAt): self
    {
        return new self(
            id: $member->id,
            name: $member->name,
            email: $member->email,
            role: $member->roleName(),
            status: $member->status,
            isFreelancer: $member->is_freelancer,
            capacityHours: $member->capacity_hours,
            startOn: $member->start_on?->toDateString(),
            brands: array_values($member->brands->sortBy('name')->map(fn (Brand $brand): BrandData => BrandData::fromBrand($brand))->all()),
            memberSince: $member->joined_at,
            lastLoginAt: $lastLoginAt,
        );
    }
}
