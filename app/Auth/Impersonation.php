<?php

declare(strict_types=1);

namespace App\Auth;

use App\Enums\LoginMethod;
use App\Exceptions\ActionRefused;
use App\Models\ImpersonationToken;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spec IM2–IM6. An impersonated session is an ordinary login as the target, with the
 * real person, the tenant and the start time kept in the session.
 */
final readonly class Impersonation
{
    public const string BY_KEY = 'impersonation.by';

    public const string TENANT_KEY = 'impersonation.tenant';

    public const string STARTED_KEY = 'impersonation.started_at';

    public const int LINK_MINUTES = 5;

    public const int SESSION_MINUTES = 120;

    public function __construct(private ImpersonationRules $rules) {}

    /** Returns the token for the link. Needs the tenant to be current. */
    public function issue(User $actor, User $target, Tenant $tenant): string
    {
        $refusal = $this->rules->refusal($actor, $target, $tenant);

        if ($refusal !== null) {
            throw new ActionRefused($refusal);
        }

        $token = Str::random(64);

        ImpersonationToken::query()->create([
            'token_hash' => self::hash($token),
            'issued_by' => $actor->id,
            'target_user_id' => $target->id,
            'tenant_id' => $tenant->id,
            'expires_at' => now()->addMinutes(self::LINK_MINUTES),
        ]);

        return $token;
    }

    /**
     * The link is meant to be opened in a separate, logged-out window (a private window),
     * so the admin keeps their own session; the token alone identifies the impersonation.
     */
    public function usable(string $token): ?ImpersonationToken
    {
        return ImpersonationToken::query()
            ->where('token_hash', self::hash($token))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * Uses the token and turns this browser's session, whatever it was, into a new one as
     * the target. Returns the tenant to go to, or null if another request used the token first.
     */
    public function start(Request $request, ImpersonationToken $token): ?Tenant
    {
        $consumed = DB::connection('landlord')->transaction(function () use ($token): bool {
            $locked = ImpersonationToken::query()->whereKey($token->id)->whereNull('consumed_at')->lockForUpdate()->first();
            $locked?->forceFill(['consumed_at' => now()])->save();

            return $locked !== null;
        });

        if (! $consumed) {
            return null;
        }

        $tenant = Tenant::query()->findOrFail($token->tenant_id);
        $target = User::query()->findOrFail($token->target_user_id);
        $actor = User::query()->findOrFail($token->issued_by);
        $refusal = $tenant->execute(fn (): ?string => $this->rules->refusal($actor, $target, $tenant));

        if ($refusal !== null) {
            throw new ActionRefused($refusal);
        }

        $request->session()->invalidate();
        Auth::guard('web')->login($target);
        $request->session()->regenerateToken();
        $request->session()->put([
            self::BY_KEY => $actor->id,
            self::TENANT_KEY => $tenant->id,
            self::STARTED_KEY => now()->getTimestamp(),
            CompleteLogin::METHOD_KEY => LoginMethod::Impersonation->value,
            CompleteLogin::AT_KEY => now()->getTimestamp(),
        ]);

        $target->loginEvents()->create([
            'method' => LoginMethod::Impersonation,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $tenant;
    }

    /** Ends the impersonated session by logging it out (IM5). */
    public function end(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public static function isActive(Session $session): bool
    {
        return self::impersonatorId($session) !== null;
    }

    public static function impersonatorId(Session $session): ?string
    {
        $id = $session->get(self::BY_KEY);

        return is_string($id) ? $id : null;
    }

    public static function tenantId(Session $session): ?string
    {
        $id = $session->get(self::TENANT_KEY);

        return is_string($id) ? $id : null;
    }

    /** The limit applies in production only (Q7): staging is used for long demos. */
    public static function endsAt(Session $session): ?CarbonImmutable
    {
        $started = $session->get(self::STARTED_KEY);

        if (! app()->isProduction() || ! is_int($started)) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp($started)->addMinutes(self::SESSION_MINUTES);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
