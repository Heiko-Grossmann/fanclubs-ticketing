<?php

namespace App\Support;

use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\TripCategory;

/**
 * Seat counts of a trip: held seats per category and bus-only, open requests, waitlist.
 * Inside a booking, create it after taking the booking lock to get consistent numbers.
 */
final class TripOccupancy
{
    /**
     * @param  array<int, array<string, int>>  $byCategory  category id → status value → count
     * @param  array<string, int>  $busOnly  status value → count
     */
    private function __construct(
        private readonly Trip $trip,
        private readonly array $byCategory,
        private readonly array $busOnly,
    ) {}

    public static function for(Trip $trip): self
    {
        $rows = OrderItem::query()
            ->where('trip_id', $trip->id)
            ->selectRaw('type, trip_category_id, status, count(*) as total')
            ->groupBy('type', 'trip_category_id', 'status')
            ->toBase()
            ->get();

        $byCategory = [];
        $busOnly = [];

        foreach ($rows as $row) {
            if ($row->type === OrderItemType::BusOnly->value) {
                $busOnly[$row->status] = (int) $row->total;
            } else {
                $byCategory[(int) $row->trip_category_id][$row->status] = (int) $row->total;
            }
        }

        return new self($trip, $byCategory, $busOnly);
    }

    public function held(TripCategory $category): int
    {
        return $this->count($this->byCategory[$category->id] ?? [], OrderItemStatus::holdingSeat());
    }

    public function free(TripCategory $category): int
    {
        return max(0, $category->quantity - $this->held($category));
    }

    public function requested(TripCategory $category): int
    {
        return $this->count($this->byCategory[$category->id] ?? [], [OrderItemStatus::Requested]);
    }

    public function waitlisted(TripCategory $category): int
    {
        return $this->count($this->byCategory[$category->id] ?? [], [OrderItemStatus::Waitlisted]);
    }

    /**
     * @param  list<OrderItemStatus>  $statuses
     */
    public function countFor(TripCategory $category, array $statuses): int
    {
        return $this->count($this->byCategory[$category->id] ?? [], $statuses);
    }

    public function heldBusOnly(): int
    {
        return $this->count($this->busOnly, OrderItemStatus::holdingSeat());
    }

    public function freeBusOnly(): int
    {
        return max(0, $this->trip->busOnlySeats() - $this->heldBusOnly());
    }

    public function heldTickets(): int
    {
        return (int) $this->trip->categories->sum(fn (TripCategory $c) => $this->held($c));
    }

    /**
     * @param  array<string, int>  $counts
     * @param  list<OrderItemStatus>  $statuses
     */
    private function count(array $counts, array $statuses): int
    {
        return array_sum(array_map(fn (OrderItemStatus $s) => $counts[$s->value] ?? 0, $statuses));
    }
}
