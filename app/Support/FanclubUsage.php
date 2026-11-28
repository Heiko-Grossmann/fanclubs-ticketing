<?php

namespace App\Support;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Enums\TripStatus;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use Carbon\CarbonImmutable;

/**
 * Usage figures of a fanclub for the platform admin (basis for billing).
 * Computed from the booking data, grouped by match month; nothing personal leaves this class.
 */
final class FanclubUsage
{
    /**
     * @return array{
     *     members: int, admins: int, pending: int, trips: int, upcoming: int,
     *     months: list<array{month: string, label: string, trips: int, orders: int, tickets: int, paid: int}>
     * }
     */
    public static function for(Fanclub $fanclub, int $months = 12, int $ahead = 3): array
    {
        $id = $fanclub->id;
        $from = CarbonImmutable::today()->startOfMonth()->subMonths($months - 1);
        $to = CarbonImmutable::today()->startOfMonth()->addMonths($ahead)->endOfMonth();
        $monthExpr = "DATE_FORMAT(trips.match_date, '%Y-%m')";

        $memberships = Membership::acrossFanclubs()->where('fanclub_id', $id);

        $trips = Trip::acrossFanclubs()->where('fanclub_id', $id)
            ->where('status', '!=', TripStatus::Draft)
            ->whereBetween('match_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("{$monthExpr} as month, count(*) as n")
            ->groupBy('month')->pluck('n', 'month');

        $orders = Order::acrossFanclubs()->where('orders.fanclub_id', $id)
            ->join('trips', 'trips.id', '=', 'orders.trip_id')
            ->whereBetween('trips.match_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("{$monthExpr} as month, count(*) as n")
            ->groupBy('month')->pluck('n', 'month');

        $tickets = OrderItem::acrossFanclubs()->where('order_items.fanclub_id', $id)
            ->join('trips', 'trips.id', '=', 'order_items.trip_id')
            ->where('order_items.type', OrderItemType::Ticket)
            ->whereIn('order_items.status', OrderItemStatus::holdingSeat())
            ->whereBetween('trips.match_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("{$monthExpr} as month, count(*) as n, sum(order_items.status in (?, ?)) as paid",
                [OrderItemStatus::Paid->value, OrderItemStatus::Assigned->value])
            ->groupBy('month')->get()->keyBy('month');

        $rows = [];
        for ($m = $from; $m->lte($to); $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $rows[] = [
                'month' => $key,
                'label' => $m->isoFormat('MMM YYYY'),
                'trips' => (int) ($trips[$key] ?? 0),
                'orders' => (int) ($orders[$key] ?? 0),
                'tickets' => (int) ($tickets[$key]->n ?? 0),
                'paid' => (int) ($tickets[$key]->paid ?? 0),
            ];
        }

        return [
            'members' => (clone $memberships)->where('status', MembershipStatus::Active)->count(),
            'admins' => (clone $memberships)->where('status', MembershipStatus::Active)->where('role', MembershipRole::Admin)->count(),
            'pending' => (clone $memberships)->where('status', MembershipStatus::Pending)->count(),
            'trips' => Trip::acrossFanclubs()->where('fanclub_id', $id)->where('status', '!=', TripStatus::Draft)->count(),
            'upcoming' => Trip::acrossFanclubs()->where('fanclub_id', $id)->where('status', '!=', TripStatus::Draft)
                ->whereDate('match_date', '>=', today())->count(),
            'months' => array_reverse($rows),
        ];
    }
}
