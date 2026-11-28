<?php

namespace App\Support;

use App\Models\Fanclub;
use Illuminate\Support\Facades\DB;

/**
 * Serializes all seat-changing operations of one fanclub (bookings, allocations, returns).
 *
 * Locks the fanclub row inside a transaction. This prevents overbooking and keeps order
 * numbers gapless. Bookings of one fanclub are few enough for a single lock.
 */
final class BookingLock
{
    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function run(int $fanclubId, callable $callback): mixed
    {
        return DB::transaction(function () use ($fanclubId, $callback) {
            Fanclub::query()->whereKey($fanclubId)->lockForUpdate()->firstOrFail();

            return $callback();
        });
    }
}
