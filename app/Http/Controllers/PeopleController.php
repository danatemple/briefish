<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\People\AddPerson;
use App\Actions\People\PersonDetails;
use App\Actions\People\RemovePerson;
use App\Actions\People\UpdatePerson;
use App\Data\PersonData;
use App\Data\PersonSummaryData;
use App\Enums\MemberKind;
use App\Enums\MemberStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Spec P1–P8. Everything except show needs `people.manage` (see the routes). */
class PeopleController extends Controller
{
    public const int PER_PAGE = 25;

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'brand' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in([MemberStatus::Invited->value, MemberStatus::Active->value])],
        ]);

        $people = Member::query()
            ->where('kind', MemberKind::Person)
            ->where('status', '!=', MemberStatus::Removed)
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('email', 'ilike', '%'.addcslashes($search, '%_\\').'%')))
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->role($role))
            ->when($filters['brand'] ?? null, fn (Builder $query, string $brand) => $query->whereHas('brands', fn (Builder $brands) => $brands->whereKey($brand)))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->with(['roles', 'brands'])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $lastLogins = $this->lastLogins($people->getCollection()->map(fn (Member $member): string => $member->id)->all());

        return Inertia::render('people/index', [
            'people' => $people->through(fn (Member $member): PersonData => PersonData::fromMember($member, $lastLogins[$member->id] ?? null)),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $actor, AddPerson $addPerson): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            ...PersonDetails::rules($request->input('role')),
        ]);

        $addPerson->handle($actor, Tenant::currentOrFail(), $validated['email'], $validated['name'], PersonDetails::fromValidated($validated));

        return to_route('people.index');
    }

    /** P8: the full profile is for the person themselves and for `people.manage`. */
    public function show(#[CurrentUser] User $viewer, Member $member): Response
    {
        if ($viewer->id !== $member->id && Gate::denies(Permission::PeopleManage)) {
            return Inertia::render('people/show', [
                'person' => new PersonSummaryData($member->id, $member->name, $member->roleName()),
            ]);
        }

        return Inertia::render('people/show', [
            'person' => PersonData::fromMember($member->load('brands'), $this->lastLogins([$member->id])[$member->id] ?? null),
        ]);
    }

    public function update(Request $request, #[CurrentUser] User $actor, Member $member, UpdatePerson $updatePerson): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            ...PersonDetails::rules($request->input('role')),
        ]);

        $name = $validated['name'] ?? null;
        $updatePerson->handle($actor, $member, PersonDetails::fromValidated($validated), is_string($name) ? $name : null);

        return to_route('people.show', $member);
    }

    public function destroy(#[CurrentUser] User $actor, Member $member, RemovePerson $removePerson): RedirectResponse
    {
        $removePerson->handle($actor, Tenant::currentOrFail(), $member);

        return to_route('people.index');
    }

    /**
     * @param  array<int, string>  $memberIds
     * @return array<string, CarbonImmutable|null>
     */
    private function lastLogins(array $memberIds): array
    {
        return User::query()->whereKey($memberIds)->get(['id', 'last_login_at'])
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->last_login_at])
            ->all();
    }
}
