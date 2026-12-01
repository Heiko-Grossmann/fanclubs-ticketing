<?php

namespace App\Actions;

use App\Enums\AllocationMode;
use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Mail\WaitlistPromotedMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Support\Audit;
use App\Support\TripOccupancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Moves waiting tickets up as soon as seats are free (fixed quota with waitlist only).
 *
 * Order of arrival counts (oldest item first). Tickets wanted "only together" (same waitlist_group)
 * move up only as a whole; a group that does not fit is skipped and later entries that fit move up.
 * Promoted tickets become "booked" (reserved, confirmed by the payment request); the member gets a mail.
 *
 * Must run inside BookingLock: callers are PlaceOrder (before new tickets take free seats),
 * confirmed returns and trip changes.
 */
final class PromoteWaitlist
{
    /**
     * @return int number of promoted tickets
     */
    public function handle(Trip $trip): int
    {
        if ($trip->allocation_mode !== AllocationMode::Quota || ! $trip->waitlist_enabled) {
            return 0;
        }

        $trip->loadMissing('categories');
        $occupancy = TripOccupancy::for($trip);
        $free = $trip->categories->mapWithKeys(fn ($c) => [$c->id => $occupancy->free($c)])->all();

        if (array_sum($free) === 0) {
            return 0;
        }

        $waiting = OrderItem::query()
            ->where('trip_id', $trip->id)
            ->where('type', OrderItemType::Ticket)
            ->where('status', OrderItemStatus::Waitlisted)
            ->orderBy('id')
            ->get();

        // groupBy keeps the order of first appearance, i.e. by the oldest ticket of each unit.
        $units = $waiting->groupBy(fn (OrderItem $i) => $i->waitlist_group ?? "item-{$i->id}");
        $promoted = collect();

        foreach ($units as $unit) {
            $need = $unit->countBy('trip_category_id');
            $fits = $need->every(fn (int $count, int $categoryId) => ($free[$categoryId] ?? 0) >= $count);
            if (! $fits) {
                continue;
            }

            foreach ($need as $categoryId => $count) {
                $free[$categoryId] -= $count;
            }
            $promoted = $promoted->merge($unit);
        }

        if ($promoted->isEmpty()) {
            return 0;
        }

        OrderItem::query()->whereIn('id', $promoted->pluck('id'))->update(['status' => OrderItemStatus::Booked]);
        $this->notify($trip, $promoted);

        return $promoted->count();
    }

    /**
     * @param  Collection<int, OrderItem>  $promoted
     */
    private function notify(Trip $trip, Collection $promoted): void
    {
        $orders = Order::query()->whereIn('id', $promoted->pluck('order_id')->unique())->with(['user', 'fanclub'])->get();

        foreach ($orders as $order) {
            $items = $promoted->where('order_id', $order->id)
                ->map(fn (OrderItem $i) => $i->setAttribute('status', OrderItemStatus::Booked)->load('category'));
            Audit::log('order.waitlist_promoted', $order, ['items' => $items->count()]);

            if (! $order->user) {
                continue;
            }

            Mail::to($order->user->email)->queue(new WaitlistPromotedMail(
                fanclubName: $order->fanclub->name,
                tripTitle: $trip->title(),
                orderNumber: $order->number,
                lines: PlaceOrder::itemLines($items),
                orderUrl: route('fanclub.trips.show', ['fanclub' => $order->fanclub->slug, 'trip' => $trip->id]).'#bestellung',
            ));
        }
    }
}
