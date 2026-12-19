# Linting and checks

Run `composer check` from the repo root. It runs, in order, and stops at the first failure:

1. `pint --test`: PHP style (Laravel preset, plus `declare(strict_types=1)` in every file). Fix with `composer lint`.
2. `phpstan analyse`: Larastan at level 9 over `app/`, `config/`, `database/`, `routes/` and `bootstrap/app.php`.
3. `php artisan typescript:transform`: regenerates `resources/js/generated/generated.d.ts` from PHP classes marked `#[TypeScript]` (and `Data` classes) and from enums. The file is gitignored.
4. `vp check`: frontend lint (Oxlint) and formatting. Fix formatting with `npm run check:fix`.
5. `tsc --noEmit`: TypeScript in `strict` mode.
6. Pest, including the architecture tests in `tests/Arch`.

## Larastan rules

- No baseline, and no `@phpstan-ignore`. Fix the cause.
- Don't override inferred types with inline `@var`, `assert()` or casts just to silence an error.
- For the logged-in user in controllers and form requests, inject it: `#[CurrentUser] User $user`. That gives a non-null type, unlike `$request->user()`.
- Read typed config with `config()->string(...)`, `config()->integer(...)` and so on.

## Formatting scope

`vp check` doesn't format `docs/`, `.llm/`, markdown or `docker/`. Those are written by hand.
