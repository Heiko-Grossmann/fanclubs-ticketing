<?php

namespace App\Http\Controllers;

use App\Actions\PlaceOrder;
use App\Enums\AdvanceAccess;
use App\Enums\AllocationMode;
use App\Enums\BookingPhase;
use App\Enums\OrderItemType;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\TripCategory;
use App\Support\TripOccupancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Member view of a trip: prices, booking phases, countdown, own order and booking form.
 * Drafts and past trips are hidden from members; admins may preview them.
 */
class TripController extends Controller
{
    public function show(Request $request, Fanclub $fanclub, Trip $trip): View
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('membership');
        $user = $request->user();
        $isPreview = ! $trip->isVisibleToMembers();
        $supportPreview = (bool) $request->attributes->get('support_preview');

        abort_if($isPreview && ! $membership->isActiveAdmin() && ! $supportPreview, 404);

        $trip->load('categories');
        $phase = $trip->phase();
        $occupancy = TripOccupancy::for($trip);
        $order = Order::query()->where('trip_id', $trip->id)->where('user_id', $user->id)->with(['items.category', 'paymentRequests'])->first();

        return view('trips.show', [
            'trip' => $trip,
            'membership' => $membership,
            'phase' => $phase->shownTo($membership),
            // Actual free seats would reveal advance bookings; show the full quota until the members phase.
            'hidesAdvance' => $phase->shownTo($membership) !== $phase,
            'opensAt' => $trip->bookingOpensFor($membership->advance_access, isClubMember: $membership->is_club_member),
            'isPreview' => $isPreview,
            'occupancy' => $occupancy,
            'order' => $order,
            'booking' => $isPreview || $supportPreview ? null : $this->bookingOptions($trip, $phase, $membership, $user->first_name, $user->last_name, $user->email, $order, $occupancy),
        ]);
    }

    /**
     * Current free seats for the open booking form (polled every few seconds). Only a hint:
     * nothing is reserved, PlaceOrder checks again under the booking lock.
     */
    public function availability(Request $request, Fanclub $fanclub, Trip $trip): JsonResponse
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('membership');
        abort_unless($trip->isVisibleToMembers(), 404);

        $phase = $trip->phase();
        if (! $phase->acceptsBookings() || $phase->shownTo($membership) !== $phase) {
            // Closed, or an advance phase this member must not see.
            return response()->json(['open' => false]);
        }

        $trip->load('categories');
        $occupancy = TripOccupancy::for($trip);
        $order = Order::query()->where('trip_id', $trip->id)->where('user_id', $request->user()->id)->with('items')->first();

        return response()->json([
            'open' => true,
            'categories' => array_map(
                fn (array $c) => ['id' => $c['id'], 'free' => $c['free'], 'available' => $c['available']],
                $this->categoryOptions($trip, $phase, $occupancy),
            ),
            'maxBus' => $this->maxBusOnly($phase, $occupancy, $order?->activeBusOnlyCount() ?? 0),
        ]);
    }

    /**
     * Bookable categories with free seats (null in request mode) and whether they can be chosen.
     *
     * @return list<array{id: int, name: string, price: float|int, free: int|null, available: bool}>
     */
    private function categoryOptions(Trip $trip, BookingPhase $phase, TripOccupancy $occupancy): array
    {
        $isAdvance = $phase === BookingPhase::Advance;
        $isRequest = $trip->allocation_mode === AllocationMode::Request && ! $isAdvance;
        $canWaitlist = $trip->waitlist_enabled && ! $isAdvance && ! $isRequest;

        return $trip->categories->map(fn (TripCategory $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'price' => $c->price_cents / 100,
            'free' => $isRequest ? null : $occupancy->free($c),
            'available' => $isRequest || $canWaitlist || $occupancy->free($c) > 0,
        ])->values()->all();
    }

    private function maxBusOnly(BookingPhase $phase, TripOccupancy $occupancy, int $activeBus): int
    {
        return $phase === BookingPhase::Advance ? 0 : max(0, min(PlaceOrder::MAX_BUS_ONLY - $activeBus, $occupancy->freeBusOnly()));
    }

    /**
     * What this member may book right now (null if nothing). The server checks it all again on submit.
     *
     * @return array<string, mixed>|null
     */
    private function bookingOptions(Trip $trip, BookingPhase $phase, Membership $membership, string $firstName, string $lastName, string $email, ?Order $order, TripOccupancy $occupancy): ?array
    {
        if (! $phase->acceptsBookings()) {
            return null;
        }

        if (! $membership->is_club_member && $phase !== BookingPhase::Open) {
            return null;
        }

        $isAdvance = $phase === BookingPhase::Advance;
        if ($isAdvance && $membership->advance_access === AdvanceAccess::None) {
            return null;
        }

        $activeTickets = $order?->activeTicketCount() ?? 0;
        $activeBus = $order?->activeBusOnlyCount() ?? 0;
        $maxTickets = max(0, ($isAdvance ? $trip->advance_limit : PlaceOrder::MAX_TICKETS) - $activeTickets);
        $maxBus = $this->maxBusOnly($phase, $occupancy, $activeBus);

        $isRequest = $trip->allocation_mode === AllocationMode::Request && ! $isAdvance;
        $canWaitlist = $trip->waitlist_enabled && ! $isAdvance && ! $isRequest;
        $categories = $this->categoryOptions($trip, $phase, $occupancy);

        $isOwn = fn (OrderItem $i) => $i->type === OrderItemType::Ticket && $i->status->isActive()
            && mb_strtolower(trim($i->first_name)) === mb_strtolower(trim($firstName))
            && mb_strtolower(trim($i->last_name)) === mb_strtolower(trim($lastName));
        $hasOwnTicket = $order?->items->contains($isOwn) ?? false;

        $hasAvailableCategory = collect($categories)->contains(fn ($c) => $c['available']);
        if (($maxTickets === 0 || ! $hasAvailableCategory) && $maxBus === 0) {
            return null;
        }

        return [
            'isAdvance' => $isAdvance,
            'isRequest' => $isRequest,
            'canWaitlist' => $canWaitlist,
            'allowNonMembers' => $phase === BookingPhase::Open,
            'maxTickets' => $hasAvailableCategory ? $maxTickets : 0,
            'maxBus' => $maxBus,
            'activeTickets' => $activeTickets,
            'busPrice' => $trip->bus_price_cents / 100,
            'surcharge' => $trip->non_member_surcharge_cents / 100,
            'categories' => $categories,
            // In advance phase the first ticket must be the member's own; prefill it on the first booking.
            'own' => ['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email, 'is_member' => $membership->is_club_member ? '1' : '0'],
            'prefillOwn' => ! $hasOwnTicket && $order === null,
            'lockOwn' => $isAdvance && ! $hasOwnTicket,
            'contactEmail' => $order?->contact_email ?? '',
            'contactPhone' => $order?->contact_phone ?? '',
        ];
    }
}
