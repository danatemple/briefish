<?php

declare(strict_types=1);

namespace App\People;

use App\Data\PersonReferenceData;
use App\Enums\MemberStatus;
use App\Models\Member;
use Illuminate\Support\Str;

/** Spec P10. Needs a tenant to be current. */
final class PersonReferences
{
    /**
     * @param  list<string>  $memberIds
     * @return array<string, PersonReferenceData>
     */
    public function resolve(array $memberIds): array
    {
        $members = Member::query()->whereKey(array_values(array_filter(array_unique($memberIds), Str::isUuid(...))))->get()->keyBy('id');

        $references = [];

        foreach ($memberIds as $id) {
            $member = $members->get($id);
            $references[$id] = $member === null
                ? new PersonReferenceData($id, PersonReferenceData::NO_LONGER_HERE, isFormer: true)
                : new PersonReferenceData($id, $member->name, isFormer: $member->status === MemberStatus::Removed);
        }

        return $references;
    }
}
