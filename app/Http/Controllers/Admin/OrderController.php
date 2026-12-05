<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ProcessOrders;
use App\Actions\PromoteWaitlist;
use App\Enums\AllocationMode;
use App\Enums\MemberMatch;
use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Support\Audit;
use App\Support\BookingLock;
use App\Support\Csv;
use App\Support\MemberMatcher;
use App\Support\Money;
use App\Support\TripOccupancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin order overview per trip: occupancy, member check, filters, bulk actions
 * (valid, payment request, paid, assigned, returns, message), item actions, exports and change log.
 */
class OrderController extends Controller
{
    public const ITEM_ACTIONS = ['allocate', 'waitlist', 'reject', 'confirm_return', 'decline_return', 'set_member', 'set_non_member', 'dissolve_group'];

    public function index(Request $request, Fanclub $fanclub, Trip $trip): View
    {
        $trip->load('categories');

        $orders = Order::query()
            ->where('trip_id', $trip->id)
            ->with(['user', 'items.category', 'paymentRequests', 'reviewer'])
            ->orderBy('sequence')
            ->get();

        $matcher = MemberMatcher::forCurrentFanclub();
        $matches = $this->memberMatches($orders, $matcher);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
            'review' => (string) $request->query('review', ''),
            'check' => (string) $request->query('check', ''),
        ];
        $filtered = $this->filter($orders, $filters, $matches);

        return view('admin.orders.index', [
            'trip' => $trip,
            'orders' => $filtered,
            'totalOrders' => $orders->count(),
            'occupancy' => TripOccupancy::for($trip),
            'matches' => $matches,
            'hasMemberList' => ! $matcher->isEmpty(),
            'filters' => $filters,
            'bank' => $fanclub->bankAccount(),
            // only treasurers record payments, admins need the flag too; never in support sessions
            'isTreasurer' => self::isTreasurer($request),
            'suggestedDueOn' => $fanclub->suggestedPaymentDueDate($trip),
            'log' => $this->changeLog($fanclub, $trip, $orders),
            'counts' => [
                'pendingReview' => $orders->where('review_status', OrderReviewStatus::Pending)->count(),
                'returns' => $orders->filter(fn (Order $o) => $o->hasItemWithStatus(OrderItemStatus::ReturnRequested))->count(),
                'paymentPending' => $orders->filter(fn (Order $o) => $o->hasItemWithStatus(OrderItemStatus::PaymentPending))->count(),
            ],
        ]);
    }

    /**
     * Bulk action on the selected orders.
     */
    public function bulk(Request $request, Fanclub $fanclub, Trip $trip, ProcessOrders $process): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(ProcessOrders::ACTIONS)],
            'orders' => ['required', 'array', 'min:1', 'max:500'],
            'orders.*' => ['integer'],
            'due_on' => ['nullable', 'required_if:action,request_payment', 'date_format:Y-m-d',
                'after_or_equal:'.today()->toDateString(), 'before_or_equal:'.$trip->match_date->toDateString()],
            'subject' => ['nullable', 'required_if:action,message,decline', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'body' => ['nullable', 'required_if:action,message,decline', 'string', 'max:5000'],
        ], [
            'orders.required' => 'Bitte wähle mindestens eine Bestellung aus.',
            'due_on.before_or_equal' => 'Die Zahlungsfrist darf höchstens bis zum Spieltag gehen.',
            'due_on.after_or_equal' => 'Die Zahlungsfrist darf nicht in der Vergangenheit liegen.',
        ], [
            'due_on' => 'Zahlungsfrist', 'subject' => 'Betreff', 'body' => 'Nachricht', 'orders' => 'Bestellungen',
        ]);

        abort_if($data['action'] === 'mark_paid' && ! self::isTreasurer($request), 403, 'Zahlungseingänge vermerken nur Kassenwarte.');

        $result = $process->handle($fanclub, $trip, $data['action'], array_map('intval', $data['orders']), array_filter([
            'due_on' => isset($data['due_on']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['due_on']) : null,
            'subject' => isset($data['subject']) ? trim($data['subject']) : null,
            'body' => $data['body'] ?? null,
        ], fn ($v) => $v !== null));

        $labels = [
            'validate' => 'als gültig markiert',
            'request_payment' => 'Zahlungsaufforderung gesendet',
            'mark_paid' => 'als bezahlt markiert',
            'mark_assigned' => 'als zugewiesen markiert',
            'confirm_returns' => 'Abgabe bestätigt',
            'decline' => 'Absage gesendet',
            'message' => 'Nachricht gesendet',
        ];
        $message = "{$result['done']} ".($result['done'] === 1 ? 'Bestellung' : 'Bestellungen').": {$labels[$data['action']]}.";
        if ($result['skipped'] > 0) {
            $message .= " {$result['skipped']} übersprungen (".implode('; ', array_slice($result['notes'], 0, 5))
                .(count($result['notes']) > 5 ? ' …' : '').').';
        }
        if ($result['without_mail'] !== []) {
            $message .= ' Ohne E-Mail (Konto gelöscht): '.implode(', ', $result['without_mail']).'.';
        }
        $message .= self::promotedNote($result['promoted'] ?? 0);

        return back()->with('status', $message);
    }

    public static function isTreasurer(Request $request): bool
    {
        return (bool) $request->attributes->get('membership')?->isActiveTreasurer();
    }

    private static function promotedNote(int $promoted): string
    {
        return $promoted > 0
            ? " {$promoted} ".($promoted === 1 ? 'Ticket ist' : 'Tickets sind').' von der Warteliste nachgerückt (Mail an die Besteller).'
            : '';
    }

    public function updateItem(Request $request, Fanclub $fanclub, Trip $trip, OrderItem $item): RedirectResponse
    {
        abort_unless($item->trip_id === $trip->id, 404);
        $action = $request->validate(['action' => ['required', Rule::in(self::ITEM_ACTIONS)]])['action'];

        $message = BookingLock::run($trip->fanclub_id, function () use ($trip, $item, $action): string {
            $trip = Trip::query()->with('categories')->findOrFail($trip->id);
            $item = OrderItem::query()->with('category')->findOrFail($item->id);

            if (in_array($action, ['set_member', 'set_non_member'], true)) {
                return $this->changeMemberFlag($trip, $item, $action === 'set_member');
            }
            if ($action === 'dissolve_group') {
                return $this->dissolveGroup($item);
            }
            // "Only together": a waiting group is allocated as a whole or not at all.
            if ($action === 'allocate' && $item->waitlist_group !== null && $item->status === OrderItemStatus::Waitlisted) {
                return $this->allocateGroup($trip, $item);
            }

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

            // A returned seat goes to the waitlist first.
            $promoted = $action === 'confirm_return' ? app(PromoteWaitlist::class)->handle($trip) : 0;

            return "{$item->fullName()}: {$to->label()}.".self::promotedNote($promoted);
        });

        return back()->with('status', $message);
    }

    /**
     * Correct "member yes/no" of a ticket holder or bus passenger after the member check.
     * The price follows (surcharge of the trip); only before a payment request covers the item.
     */
    private function changeMemberFlag(Trip $trip, OrderItem $item, bool $isMember): string
    {
        if ($item->payment_request_id !== null) {
            throw ValidationException::withMessages(['item' => 'Für diese Position wurde schon eine Zahlungsaufforderung verschickt. Eine Preisänderung regelst du bitte direkt mit dem Besteller.']);
        }
        if (! $item->status->isActive() || $item->is_member === $isMember) {
            throw ValidationException::withMessages(['item' => 'Diese Position kann nicht geändert werden.']);
        }

        $before = ['is_member' => $item->is_member, 'price_cents' => $item->price_cents];
        $surcharge = $trip->surchargeFor($isMember);

        $item->update([
            'is_member' => $isMember,
            'price_cents' => $item->price_cents - $item->surcharge_cents + $surcharge,
            'surcharge_cents' => $surcharge,
        ]);

        Audit::log('order_item.member_changed', $item, [
            'is_member' => ['from' => $before['is_member'], 'to' => $isMember],
            'price_cents' => ['from' => $before['price_cents'], 'to' => $item->price_cents],
        ]);

        return "{$item->fullName()}: jetzt ".($isMember ? 'Mitglied' : 'Nichtmitglied').', '.Money::format($item->price_cents).'.';
    }

    /**
     * CSV for the club ("verein": tickets to assign) or the bus list ("bus": everyone on the bus).
     */
    public function export(Request $request, Fanclub $fanclub, Trip $trip, string $type): StreamedResponse
    {
        abort_unless(in_array($type, ['verein', 'bus'], true), 404);
        $all = $request->boolean('alle');

        $items = OrderItem::query()
            ->where('trip_id', $trip->id)
            ->with(['category', 'order'])
            ->when($type === 'verein', fn ($q) => $q->where('type', OrderItemType::Ticket)
                ->whereIn('status', $all ? OrderItemStatus::holdingSeat() : [OrderItemStatus::Paid, OrderItemStatus::Assigned]))
            ->when($type === 'bus', fn ($q) => $q->whereIn('status', OrderItemStatus::holdingSeat()))
            ->get()
            ->sortBy(fn (OrderItem $i) => mb_strtolower($i->last_name.' '.$i->first_name))
            ->values();

        Audit::log('trip.exported', $trip, ['type' => $type, 'scope' => $all ? 'all' : 'default', 'rows' => $items->count()]);

        $slug = str($trip->opponent)->slug()->limit(30, '');
        $date = $trip->match_date->format('Y-m-d');

        if ($type === 'verein') {
            return Csv::download("vereinsliste-{$date}-{$slug}.csv", ['Vorname', 'Nachname', 'E-Mail', 'Kategorie'],
                $items->map(fn (OrderItem $i) => [$i->first_name, $i->last_name, $i->email, $i->category?->name]));
        }

        return Csv::download("busliste-{$date}-{$slug}.csv", ['Nr', 'Nachname', 'Vorname', 'Platz', 'Bestellung', 'Status'],
            $items->map(fn (OrderItem $i, int $n) => [
                $n + 1, $i->last_name, $i->first_name,
                $i->type === OrderItemType::BusOnly ? 'Nur Bus' : $i->category?->name,
                $i->order?->number, $i->status->label(),
            ]));
    }

    /**
     * Member check for member tickets that are still relevant.
     *
     * @param  Collection<int, Order>  $orders
     * @return array<int, array{result: MemberMatch, suggestion: string|null}> by item id
     */
    private function memberMatches(Collection $orders, MemberMatcher $matcher): array
    {
        if ($matcher->isEmpty()) {
            return [];
        }

        $matches = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($item->is_member && $item->status->isActive()) {
                    $matches[$item->id] = $matcher->match($item->first_name, $item->last_name);
                }
            }
        }

        return $matches;
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @param  array{q: string, status: string, review: string, check: string}  $filters
     * @param  array<int, array{result: MemberMatch, suggestion: string|null}>  $matches
     * @return Collection<int, Order>
     */
    private function filter(Collection $orders, array $filters, array $matches): Collection
    {
        $needle = mb_strtolower($filters['q']);
        $status = OrderItemStatus::tryFrom($filters['status']);
        $review = OrderReviewStatus::tryFrom($filters['review']);

        return $orders->filter(function (Order $order) use ($needle, $status, $review, $filters, $matches): bool {
            if ($review !== null && $order->review_status !== $review) {
                return false;
            }
            if ($status !== null && ! $order->hasItemWithStatus($status)) {
                return false;
            }
            if ($filters['check'] === 'problem' && ! $order->items->contains(
                fn (OrderItem $i) => isset($matches[$i->id]) && $matches[$i->id]['result'] !== MemberMatch::Exact
            )) {
                return false;
            }
            if ($needle !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $order->number, $order->user?->full_name, $order->user?->email, $order->contact_email,
                    ...$order->items->map(fn (OrderItem $i) => $i->fullName().' '.$i->email)->all(),
                ]));

                return str_contains($haystack, $needle);
            }

            return true;
        })->values();
    }

    /**
     * Admin and member actions on this trip and its orders, newest first.
     *
     * @param  Collection<int, Order>  $orders
     * @return Collection<int, AuditLog>
     */
    private function changeLog(Fanclub $fanclub, Trip $trip, Collection $orders): Collection
    {
        $itemIds = $orders->flatMap(fn (Order $o) => $o->items->pluck('id'))->all();

        return AuditLog::query()
            ->forFanclub($fanclub)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('subject_type', $trip->getMorphClass())->where('subject_id', $trip->id))
                ->orWhere(fn ($q) => $q->where('subject_type', (new Order)->getMorphClass())->whereIn('subject_id', $orders->pluck('id')))
                ->orWhere(fn ($q) => $q->where('subject_type', (new OrderItem)->getMorphClass())->whereIn('subject_id', $itemIds)))
            ->with('user')
            ->latest('id')
            ->limit(100)
            ->get();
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
     * @return Collection<int, OrderItem>
     */
    private function waitingGroup(OrderItem $item): Collection
    {
        return OrderItem::query()->with('category')
            ->where('order_id', $item->order_id)
            ->where('waitlist_group', $item->waitlist_group)
            ->where('status', OrderItemStatus::Waitlisted)
            ->orderBy('id')
            ->get();
    }

    private function allocateGroup(Trip $trip, OrderItem $item): string
    {
        $group = $this->waitingGroup($item);
        $occupancy = TripOccupancy::for($trip);

        foreach ($group->groupBy('trip_category_id') as $items) {
            $category = $items->first()->category;
            $free = $occupancy->free($category);
            if ($free < $items->count()) {
                $this->fail("Die Gruppe ({$group->count()} Tickets, nur zusammen) passt nicht: {$category->name} hat nur {$free} frei. "
                    .'Sag die Gruppe ab oder löse sie nach Rücksprache mit dem Besteller auf.');
            }
        }

        $to = $trip->allocation_mode === AllocationMode::Request ? OrderItemStatus::Allocated : OrderItemStatus::Booked;
        foreach ($group as $member) {
            $member->update(['status' => $to]);
            Audit::log('order_item.allocate', $member, [
                'status' => ['from' => OrderItemStatus::Waitlisted->value, 'to' => $to->value],
                'group' => $group->count(),
            ]);
        }

        return 'Gruppe zugeteilt ('.$group->count().' Tickets): '.$group->map->fullName()->join(', ').". {$to->label()}.";
    }

    /**
     * After talking to the customer: the tickets may be allocated one by one.
     */
    private function dissolveGroup(OrderItem $item): string
    {
        if ($item->waitlist_group === null || $item->status !== OrderItemStatus::Waitlisted) {
            $this->fail('Diese Position gehört zu keiner wartenden Gruppe.');
        }

        $group = $this->waitingGroup($item);
        OrderItem::query()->whereKey($group->pluck('id'))->update(['waitlist_group' => null]);
        Audit::log('order_item.group_dissolved', $item, ['items' => $group->count(), 'names' => $group->map->fullName()->all()]);

        return "Gruppe aufgelöst ({$group->count()} Tickets): Die Tickets lassen sich jetzt einzeln zuteilen.";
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
