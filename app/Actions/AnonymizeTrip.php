<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Deletion concept: removes all personal data of a past trip's bookings.
 *
 * Kept: order numbers, categories, prices, statuses and payment requests (accounting, usage figures).
 * Removed: ticket holder names and e-mails, the link to the member's account, contact data,
 * and the personal details in the change log of these orders.
 */
final class AnonymizeTrip
{
    public const PLACEHOLDER_NAME = 'Anonymisiert';

    public function handle(Trip $trip): void
    {
        DB::transaction(function () use ($trip): void {
            $orders = Order::acrossFanclubs()->where('trip_id', $trip->id);
            $orderIds = (clone $orders)->pluck('id');
            $memberIds = (clone $orders)->whereNotNull('user_id')->pluck('user_id');
            $itemIds = OrderItem::acrossFanclubs()->where('trip_id', $trip->id)->pluck('id');

            OrderItem::acrossFanclubs()->where('trip_id', $trip->id)->update([
                'first_name' => self::PLACEHOLDER_NAME,
                'last_name' => '',
                'email' => null,
                'email_changed_at' => null,
            ]);

            (clone $orders)->update(['user_id' => null, 'contact_email' => null, 'contact_phone' => null]);

            $log = AuditLog::query()->where('fanclub_id', $trip->fanclub_id)
                ->where(fn ($q) => $q
                    ->where(fn ($q) => $q->where('subject_type', (new Order)->getMorphClass())->whereIn('subject_id', $orderIds))
                    ->orWhere(fn ($q) => $q->where('subject_type', (new OrderItem)->getMorphClass())->whereIn('subject_id', $itemIds)));

            (clone $log)->update(['data' => null]);
            (clone $log)->whereIn('user_id', $memberIds)->update(['user_id' => null]);

            $trip->forceFill(['anonymized_at' => now()])->saveQuietly();

            Audit::log('trip.anonymized', $trip, ['orders' => $orderIds->count(), 'items' => $itemIds->count()], $trip->fanclub);
        });
    }
}
