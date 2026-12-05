<?php

namespace App\Support;

use App\Models\Fanclub;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Test data for load tests (docs/performance.md). Never in production:
 * the commands refuse to run there, see refuse().
 */
final class LoadTest
{
    public const SLUG_PREFIX = 'lasttest-';

    public const EMAIL_PREFIX = 'lasttest-';

    public const EMAIL_DOMAIN = 'example.test';

    /** Reason why load test commands must not run here, or null. */
    public static function refuse(): ?string
    {
        return app()->environment('production')
            ? 'Lasttest-Befehle laufen nie in Produktion (APP_ENV=production).'
            : null;
    }

    /** @return Collection<int, Fanclub> */
    public static function fanclubs(): Collection
    {
        return Fanclub::query()->where('slug', 'like', self::SLUG_PREFIX.'%')->orderBy('id')->get();
    }

    public static function email(int $fanclub, int $member): string
    {
        return self::EMAIL_PREFIX."{$fanclub}-{$member}@".self::EMAIL_DOMAIN;
    }

    /**
     * Creates logged-in database sessions for the given users and returns
     * the encrypted cookie value per user id (what a browser would send).
     *
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $extra  additional session values (e.g. passed 2FA)
     * @return array<int, string>
     */
    public static function createSessions(array $userIds, array $extra = []): array
    {
        $cookieName = config('session.cookie');
        $loginKey = 'login_web_'.sha1(SessionGuard::class);
        $prefix = CookieValuePrefix::create($cookieName, Crypt::getKey());
        $now = now()->getTimestamp();
        // same format as Illuminate\Session\Store (config session.serialization)
        $encode = config('session.serialization', 'php') === 'json'
            ? fn (array $data): string => json_encode($data)
            : fn (array $data): string => serialize($data);

        $cookies = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $userId) {
                $id = Str::random(40);
                $rows[] = [
                    'id' => $id,
                    'user_id' => $userId,
                    'ip_address' => null,
                    'user_agent' => 'k6 load test',
                    'payload' => base64_encode($encode(array_merge([
                        '_token' => Str::random(40),
                        $loginKey => $userId,
                        '_flash' => ['old' => [], 'new' => []],
                    ], array_map(fn ($v) => $v === ':user_id' ? $userId : $v, $extra)))),
                    'last_activity' => $now,
                ];
                $cookies[$userId] = Crypt::encrypt($prefix.$id, false);
            }
            DB::table(config('session.table', 'sessions'))->insert($rows);
        }

        return $cookies;
    }
}
