<?php

declare(strict_types=1);

namespace App\Auth;

use App\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class LoginCodes
{
    public const int MINUTES_VALID = 15;

    public const int MAX_ATTEMPTS = 5;

    /** Issues a new code, which replaces any code still live for the same email and purpose. */
    public function issue(string $email, AuthCodePurpose $purpose): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::connection('landlord')->transaction(function () use ($email, $purpose, $code): void {
            $this->live($email, $purpose)->update(['consumed_at' => now()]);

            AuthCode::query()->create([
                'email' => $email,
                'purpose' => $purpose,
                'code_hash' => $this->hash($email, $purpose, $code),
                'expires_at' => now()->addMinutes(self::MINUTES_VALID),
            ]);
        });

        return $code;
    }

    /** Uses up the code if it is right. A wrong guess counts towards the code's attempts. */
    public function consume(string $email, AuthCodePurpose $purpose, string $code): bool
    {
        return DB::connection('landlord')->transaction(function () use ($email, $purpose, $code): bool {
            $live = $this->live($email, $purpose)->latest('created_at')->lockForUpdate()->first();

            if ($live === null || $live->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            if (! hash_equals($live->code_hash, $this->hash($email, $purpose, $code))) {
                $live->increment('attempts');

                return false;
            }

            $live->update(['consumed_at' => now()]);

            return true;
        });
    }

    public function forget(string $email): void
    {
        AuthCode::query()->where('email', $email)->delete();
    }

    /** @return Builder<AuthCode> */
    private function live(string $email, AuthCodePurpose $purpose): Builder
    {
        return AuthCode::query()
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now());
    }

    private function hash(string $email, AuthCodePurpose $purpose, string $code): string
    {
        return hash_hmac('sha256', "{$purpose->value}|{$email}|{$code}", config()->string('app.key'));
    }
}
