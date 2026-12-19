<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\EmailDomainData;
use App\Models\Tenant;
use App\Models\TenantEmailDomain;
use App\Models\User;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Spec SU1: the domains whose addresses may sign up to this tenant as Briefers. */
class EmailDomainController extends Controller
{
    /** Never names the tenant that has it. */
    public const string TAKEN = 'That domain is already in use.';

    public const string INVALID = 'Enter a domain such as example.com, without the @.';

    public function index(): Response
    {
        return Inertia::render('settings/email-domains', [
            'domains' => Tenant::currentOrFail()->emailDomains()->orderBy('domain')->get()
                ->map(fn (TenantEmailDomain $domain): EmailDomainData => new EmailDomainData($domain->id, $domain->domain))
                ->all(),
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->merge(['domain' => TenantEmailDomain::normalise($request->string('domain')->toString())]);
        $validated = $request->validate(['domain' => ['required', 'string', 'max:253', $this->domainRule()]]);

        try {
            Tenant::currentOrFail()->emailDomains()->create(['domain' => $validated['domain'], 'created_by' => $user->id]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['domain' => self::TAKEN]);
        }

        return to_route('email-domains.index');
    }

    public function destroy(string $emailDomain): RedirectResponse
    {
        Tenant::currentOrFail()->emailDomains()->whereKey($emailDomain)->firstOrFail()->delete();

        return to_route('email-domains.index');
    }

    private function domainRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $value) !== 1) {
                $fail(self::INVALID);
            } elseif (TenantEmailDomain::query()->where('domain', $value)->exists()) {
                $fail(self::TAKEN);
            }
        };
    }
}
