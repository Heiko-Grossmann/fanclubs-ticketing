<?php

namespace App\Actions;

use App\Enums\AdvanceAccess;
use App\Enums\AllocationMode;
use App\Enums\BookingPhase;
use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderReviewStatus;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\User;
use App\Support\BookingLock;
use App\Support\Money;
use App\Support\TripOccupancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Books tickets and bus-only seats for a member (first booking or "Nachbuchen").
 *
 * All rules are checked on the server under the fanclub booking lock:
 * phase and start times, advance entitlement and limit, own ticket in advance phase,
 * accounts of non-members and tickets for non-members only after release, max. 10 tickets / 10 bus-only seats per member and trip,
 * free seats per category (waitlist if enabled), free bus-only seats.
 */
final class PlaceOrder
{
    public const MAX_TICKETS = 10;

    public const MAX_BUS_ONLY = 10;

    /**
     * @param  list<array{category_id: int, first_name: string, last_name: string, email: string, is_member: bool}>  $tickets
     * @param  list<array{first_name: string, last_name: string, is_member: bool}>  $busOnly
     * @return array{order: Order, items: Collection<int, OrderItem>}
     */
    public function handle(
        Trip $trip,
        Membership $membership,
        User $user,
        array $tickets,
        array $busOnly,
        ?string $contactEmail = null,
        ?string $contactPhone = null,
        bool $keepTogether = false,
    ): array {
        return BookingLock::run($trip->fanclub_id, function () use ($trip, $membership, $user, $tickets, $busOnly, $contactEmail, $contactPhone, $keepTogether) {
            // Fresh state after taking the lock
            $trip = Trip::query()->with('categories')->findOrFail($trip->id);
            $phase = $trip->phase();

            if (! $trip->isVisibleToMembers() || ! $phase->acceptsBookings()) {
                $this->fail('Für diese Fahrt ist gerade keine Buchung möglich.');
            }

            if ($tickets === [] && $busOnly === []) {
                $this->fail('Bitte füge mindestens ein Ticket oder einen Busplatz hinzu.');
            }

            $order = Order::query()->where('trip_id', $trip->id)->where('user_id', $user->id)->with('items')->first();
            $activeTickets = $order?->activeTicketCount() ?? 0;
            $activeBusOnly = $order?->activeBusOnlyCount() ?? 0;

            $this->checkPhaseRules($trip, $phase, $membership, $user, $order, $tickets, $busOnly, $activeTickets);

            if ($activeTickets + count($tickets) > self::MAX_TICKETS) {
                $this->fail('Höchstens '.self::MAX_TICKETS.' Tickets je Mitglied und Fahrt'
                    .($activeTickets > 0 ? " (du hast bereits {$activeTickets})" : '').'. Mehr nur über den Vorstand.');
            }

            if ($activeBusOnly + count($busOnly) > self::MAX_BUS_ONLY) {
                $this->fail('Höchstens '.self::MAX_BUS_ONLY.' Busplätze ohne Ticket je Mitglied und Fahrt. Mehr nur über den Vorstand.');
            }

            // Waiting tickets get free seats before new ones (normally already done when the seats became free).
            app(PromoteWaitlist::class)->handle($trip);

            $occupancy = TripOccupancy::for($trip);
            $ticketStatuses = $this->ticketStatuses($trip, $phase, $occupancy, $tickets);

            // "Only together": if not all tickets are free, the whole submission waits as one group.
            $waitlistGroup = null;
            if ($keepTogether && count($tickets) > 1 && in_array(OrderItemStatus::Waitlisted, $ticketStatuses, true)) {
                $ticketStatuses = array_map(fn () => OrderItemStatus::Waitlisted, $ticketStatuses);
                $waitlistGroup = (string) Str::ulid();
            }

            if (count($busOnly) > $occupancy->freeBusOnly()) {
                $this->fail("Nicht genug freie Busplätze ohne Ticket (noch {$occupancy->freeBusOnly()} frei).");
            }

            $order ??= $this->newOrder($trip, $user);
            $order->fill([
                'contact_email' => $contactEmail ?? $order->contact_email,
                'contact_phone' => $contactPhone ?? $order->contact_phone,
                'consent_at' => now(),
                // New names must be checked again before the next payment request.
                'review_status' => OrderReviewStatus::Pending,
                'reviewed_at' => null,
                'reviewed_by' => null,
            ])->save();

            $items = collect();
            $categories = $trip->categories->keyBy('id');

            foreach ($tickets as $i => $ticket) {
                $category = $categories[$ticket['category_id']];
                $items->push($order->items()->create([
                    'trip_id' => $trip->id,
                    'trip_category_id' => $category->id,
                    'type' => OrderItemType::Ticket,
                    'first_name' => $ticket['first_name'],
                    'last_name' => $ticket['last_name'],
                    'email' => $ticket['email'],
                    'is_member' => $ticket['is_member'],
                    'price_cents' => $category->totalPriceCents($trip) + $trip->surchargeFor($ticket['is_member']),
                    'surcharge_cents' => $trip->surchargeFor($ticket['is_member']),
                    'status' => $ticketStatuses[$i],
                    'waitlist_group' => $waitlistGroup,
                ]));
            }

            foreach ($busOnly as $seat) {
                $items->push($order->items()->create([
                    'trip_id' => $trip->id,
                    'type' => OrderItemType::BusOnly,
                    'first_name' => $seat['first_name'],
                    'last_name' => $seat['last_name'],
                    'is_member' => $seat['is_member'],
                    'price_cents' => $trip->bus_price_cents + $trip->surchargeFor($seat['is_member']),
                    'surcharge_cents' => $trip->surchargeFor($seat['is_member']),
                    'status' => OrderItemStatus::Booked,
                ]));
            }

            return ['order' => $order->load('items.category'), 'items' => $items];
        });
    }

    /**
     * @param  list<array{category_id: int, first_name: string, last_name: string, email: string, is_member: bool}>  $tickets
     * @param  list<array{first_name: string, last_name: string, is_member: bool}>  $busOnly
     */
    private function checkPhaseRules(Trip $trip, BookingPhase $phase, Membership $membership, User $user, ?Order $order, array $tickets, array $busOnly, int $activeTickets): void
    {
        if (! $membership->is_club_member && $phase !== BookingPhase::Open) {
            $from = $trip->nonMembersFrom();
            $this->fail('Als Nichtmitglied kannst du erst nach der Freigabe der Restplätze buchen'
                .($from !== null ? ' (ab '.$from->isoFormat('dd DD.MM. HH:mm').' Uhr)' : '').'.');
        }

        $hasNonMembers = collect($tickets)->merge($busOnly)->contains(fn (array $row) => ! $row['is_member']);

        if ($hasNonMembers && $phase !== BookingPhase::Open) {
            $this->fail('Tickets und Busplätze für Nichtmitglieder sind erst nach der Freigabe der Restplätze möglich.');
        }

        if ($phase !== BookingPhase::Advance) {
            return;
        }

        if ($membership->advance_access === AdvanceAccess::None) {
            $this->fail('Die Vorabbuchung ist nur für Vorstand und VIPs. Die Buchung für alle Mitglieder startet am '
                .$trip->booking_from->isoFormat('dd DD.MM. HH:mm').' Uhr.');
        }

        if ($busOnly !== []) {
            $this->fail('Busplätze ohne Ticket sind erst ab dem Buchungsstart für alle Mitglieder buchbar.');
        }

        if ($activeTickets + count($tickets) > $trip->advance_limit) {
            $this->fail("In der Vorabbuchung sind höchstens {$trip->advance_limit} ".($trip->advance_limit === 1 ? 'Ticket' : 'Tickets').' je Person möglich.');
        }

        $isOwn = fn (string $first, string $last) => self::normalize($first) === self::normalize($user->first_name)
            && self::normalize($last) === self::normalize($user->last_name);

        $hasOwnTicket = $order?->items->contains(fn (OrderItem $i) => $i->type === OrderItemType::Ticket
            && $i->status->isActive() && $isOwn($i->first_name, $i->last_name)) ?? false;

        if (! $hasOwnTicket && ! collect($tickets)->contains(fn (array $t) => $isOwn($t['first_name'], $t['last_name']))) {
            $this->fail('In der Vorabbuchung muss ein Ticket auf deinen eigenen Namen dabei sein.');
        }
    }

    /**
     * Status per ticket row: request mode → requested; otherwise booked while seats are free,
     * then waitlisted (if enabled) or the whole booking fails.
     *
     * @param  list<array{category_id: int}>  $tickets
     * @return array<int, OrderItemStatus>
     */
    private function ticketStatuses(Trip $trip, BookingPhase $phase, TripOccupancy $occupancy, array $tickets): array
    {
        $categories = $trip->categories->keyBy('id');

        foreach ($tickets as $ticket) {
            if (! $categories->has($ticket['category_id'])) {
                $this->fail('Bitte wähle für jedes Ticket eine gültige Kategorie.');
            }
        }

        // Advance bookings are always firm, also in request mode.
        if ($trip->allocation_mode === AllocationMode::Request && $phase !== BookingPhase::Advance) {
            return array_map(fn () => OrderItemStatus::Requested, $tickets);
        }

        $canWaitlist = $trip->waitlist_enabled && $phase !== BookingPhase::Advance;
        $free = $categories->map(fn ($c) => $occupancy->free($c))->all();
        $missing = [];
        $statuses = [];

        foreach ($tickets as $i => $ticket) {
            $id = $ticket['category_id'];

            if ($free[$id] > 0) {
                $free[$id]--;
                $statuses[$i] = OrderItemStatus::Booked;
            } elseif ($canWaitlist) {
                $statuses[$i] = OrderItemStatus::Waitlisted;
            } else {
                $missing[$id] = ($missing[$id] ?? 0) + 1;
            }
        }

        if ($missing !== []) {
            $details = collect($missing)->keys()
                ->map(fn ($id) => $categories[$id]->name.': noch '.$occupancy->free($categories[$id]).' frei')
                ->implode(', ');
            $this->fail("Nicht genug freie Plätze ({$details}). Bitte passe deine Auswahl an.");
        }

        return $statuses;
    }

    private function newOrder(Trip $trip, User $user): Order
    {
        $year = (int) now()->year;
        $sequence = (int) Order::query()->where('year', $year)->max('sequence') + 1;

        return new Order([
            'trip_id' => $trip->id,
            'user_id' => $user->id,
            'year' => $year,
            'sequence' => $sequence,
            'number' => Order::formatNumber($year, $sequence),
        ]);
    }

    private static function normalize(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['booking' => $message]);
    }

    /**
     * Plain-text lines for mails (no models in queued mails).
     *
     * @param  iterable<OrderItem>  $items
     * @return list<string>
     */
    public static function itemLines(iterable $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $lines[] = sprintf('%s – %s – %s – %s', $item->fullName(), $item->description(), Money::format($item->price_cents), $item->status->label());
        }

        return $lines;
    }
}
