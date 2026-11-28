<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AllocationMode;
use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Http\Controllers\Controller;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Support\Audit;
use App\Support\BookingLock;
use App\Support\TripOccupancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Minimal admin order list per trip (step 4): allocate requests, manage the waitlist,
 * confirm or decline returns. Filters, bulk actions, member check, payment and exports: step 5.
 */
class OrderController extends Controller
{
    public const ACTIONS = ['allocate', 'waitlist', 'reject', 'confirm_return', 'decline_return'];

    public function index(Fanclub $fanclub, Trip $trip): View
    {
        $trip->load('categories');

        $orders = Order::query()
            ->where('trip_id', $trip->id)
            ->with(['user', 'items.category'])
            ->orderBy('sequence')
            ->get();

        return view('admin.orders.index', [
            'trip' => $trip,
            'orders' => $orders,
            'occupancy' => TripOccupancy::for($trip),
        ]);
    }

    public function updateItem(Request $request, Fanclub $fanclub, Trip $trip, OrderItem $item): RedirectResponse
    {
        abort_unless($item->trip_id === $trip->id, 404);
        $action = $request->validate(['action' => ['required', Rule::in(self::ACTIONS)]])['action'];

        $message = BookingLock::run($trip->fanclub_id, function () use ($trip, $item, $action): string {
            $trip = Trip::query()->with('categories')->findOrFail($trip->id);
            $item = OrderItem::query()->with('category')->findOrFail($item->id);
            $from = $item->status;

            $to = match ($action) {
                'allocate' => $this->allocate($trip, $item),
                'waitlist' => $this->expect($item, [OrderItemStatus::Requested], OrderItemStatus::Waitlisted),
                'reject' => $this->expect($item, [OrderItemStatus::Requested, OrderItemStatus::Waitlisted], OrderItemStatus::Rejected),
                'confirm_return' => $this->expect($item, [OrderItemStatus::ReturnRequested], OrderItemStatus::Returned),
                'decline_return' => $this->expect($item, [OrderItemStatus::ReturnRequested], $item->status_before_return ?? OrderItemStatus::Booked),
            };

            $item->update([
                'status' => $to,
                'status_before_return' => in_array($action, ['confirm_return', 'decline_return'], true) ? null : $item->status_before_return,
            ]);
            Audit::log("order_item.{$action}", $item, ['status' => ['from' => $from->value, 'to' => $to->value]]);

            return "{$item->fullName()}: {$to->label()}.";
        });

        return back()->with('status', $message);
    }

    /**
     * Request or waitlist entry gets a seat, if one is free in its category.
     */
    private function allocate(Trip $trip, OrderItem $item): OrderItemStatus
    {
        $this->expect($item, [OrderItemStatus::Requested, OrderItemStatus::Waitlisted], OrderItemStatus::Allocated);

        if ($item->type !== OrderItemType::Ticket || $item->category === null) {
            $this->fail('Nur Tickets können zugeteilt werden.');
        }

        if (TripOccupancy::for($trip)->free($item->category) < 1) {
            $this->fail("In der Kategorie {$item->category->name} ist kein Platz mehr frei.");
        }

        return $trip->allocation_mode === AllocationMode::Request ? OrderItemStatus::Allocated : OrderItemStatus::Booked;
    }

    /**
     * @param  list<OrderItemStatus>  $allowed
     */
    private function expect(OrderItem $item, array $allowed, OrderItemStatus $to): OrderItemStatus
    {
        if (! in_array($item->status, $allowed, true)) {
            $this->fail("Nicht möglich: {$item->fullName()} hat den Status „{$item->status->label()}“.");
        }

        return $to;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['item' => $message]);
    }
}
