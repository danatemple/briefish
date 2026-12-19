<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\BrandData;
use App\Models\Brand;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Spec B1. Brands are never deleted, so there is no destroy. */
class BrandController extends Controller
{
    public const string NAME_TAKEN = 'There is already a brand with that name.';

    public function index(): Response
    {
        return Inertia::render('brands/index', [
            'brands' => Brand::query()
                ->orderByRaw('archived_at is not null')
                ->orderBy('name')
                ->get()
                ->map(BrandData::fromBrand(...))
                ->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', $this->unusedName()],
            'colour' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $this->save(new Brand, $validated);

        return to_route('brands.index');
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60', $this->unusedName($brand)],
            'colour' => ['sometimes', 'required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $this->save($brand, $validated);

        return to_route('brands.index');
    }

    public function archive(Brand $brand): RedirectResponse
    {
        $brand->archived_at ??= now();
        $brand->save();

        return to_route('brands.index');
    }

    public function unarchive(Brand $brand): RedirectResponse
    {
        $brand->archived_at = null;
        $brand->save();

        return to_route('brands.index');
    }

    /** @param array<string, mixed> $validated */
    private function save(Brand $brand, array $validated): void
    {
        $brand->fill($validated);
        $brand->colour = mb_strtolower($brand->colour);

        try {
            $brand->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => self::NAME_TAKEN]);
        }
    }

    private function unusedName(?Brand $except = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($except): void {
            $taken = Brand::query()
                ->named(is_string($value) ? $value : '')
                ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
                ->exists();

            if ($taken) {
                $fail(self::NAME_TAKEN);
            }
        };
    }
}
