<?php

namespace App\Services;

use App\Models\LoginCode;
use Illuminate\Support\Facades\DB;

/**
 * Issues and verifies 6-digit one-time login codes.
 *
 * - valid for 10 minutes, single use
 * - stored only as HMAC-SHA256 (keyed with APP_KEY)
 * - max. 5 wrong attempts per code, then a new code is required
 * - requesting a new code invalidates older ones
 */
class LoginCodeService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public function issue(string $email): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($email, $code): void {
            LoginCode::where('email', $email)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now()]);

            LoginCode::create([
                'email' => $email,
                'code_hash' => $this->hash($email, $code),
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ]);
        });

        return $code;
    }

    public function verify(string $email, string $code): bool
    {
        return DB::transaction(function () use ($email, $code): bool {
            $loginCode = LoginCode::where('email', $email)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($loginCode === null || $loginCode->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            if (! hash_equals($loginCode->code_hash, $this->hash($email, $code))) {
                $loginCode->increment('attempts');

                return false;
            }

            $loginCode->forceFill(['used_at' => now()])->save();

            return true;
        });
    }

    private function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, (string) config('app.key'));
    }
}
