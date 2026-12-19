<?php

declare(strict_types=1);

namespace App\Actions\People;

use App\Brands\BrandAccess;
use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Exceptions\ActionRefused;
use App\Models\Brand;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spec B7: replaces a member's brand grants with the given set. Needs the member's
 * tenant to be current and the actor to have a member row there (granted_by names it).
 */
final class SetBrandGrants
{
    public function __construct(private readonly BrandAccess $brandAccess) {}

    public const string UNKNOWN_BRAND = 'One of those brands doesn\'t exist.';

    public const string NOT_GRANTABLE = 'Brands can only be granted to people in this workspace.';

    /**
     * @param  list<string>  $brandIds
     * @return array{added: list<string>, removed: list<string>}
     */
    public function handle(User $actor, Member $member, array $brandIds): array
    {
        if ($member->kind !== MemberKind::Person || $member->status === MemberStatus::Removed) {
            throw new ActionRefused(self::NOT_GRANTABLE);
        }

        $brandIds = array_values(array_unique($brandIds));

        return DB::connection('tenant')->transaction(function () use ($actor, $member, $brandIds): array {
            $this->refuseUnknown($actor, $brandIds);

            // Two changes to one member's grants at once would otherwise compute their
            // differences from the same old set.
            Member::query()->whereKey($member->id)->lockForUpdate()->first();

            $grants = DB::connection('tenant')->table('brand_member')->where('member_id', $member->id);
            /** @var list<string> $current */
            $current = $grants->clone()->pluck('brand_id')->all();

            $added = array_values(array_diff($brandIds, $current));
            $removed = array_values(array_diff($current, $brandIds));

            if ($removed !== []) {
                $grants->clone()->whereIn('brand_id', $removed)->delete();
            }

            DB::connection('tenant')->table('brand_member')->insert(array_map(fn (string $brandId): array => [
                'brand_id' => $brandId,
                'member_id' => $member->id,
                'granted_by' => $actor->id,
                'created_at' => now(),
            ], $added));

            return ['added' => $added, 'removed' => $removed];
        });
    }

    /**
     * The same refusal for a brand that doesn't exist and one the actor can't see, so
     * the answer reveals nothing.
     *
     * @param  list<string>  $brandIds
     */
    private function refuseUnknown(User $actor, array $brandIds): void
    {
        $valid = array_filter($brandIds, Str::isUuid(...));

        if (count($valid) !== count($brandIds) || $this->brandAccess->visibleTo(Brand::query(), $actor)->whereKey($valid)->count() !== count($valid)) {
            throw new ActionRefused(self::UNKNOWN_BRAND);
        }
    }
}
