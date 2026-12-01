<?php

namespace App\Http\Controllers;

use App\Actions\PlaceOrder;
use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Http\Requests\BookingRequest;
use App\Mail\OrderConfirmationMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Support\Audit;
use App\Support\BookingLock;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Member side of orders: book / book more, change ticket e-mail, give items back.
 * There is deliberately no cancellation.
 */
class OrderController extends Controller
{
    public function store(BookingRequest $request, Fanclub $fanclub, Trip $trip, PlaceOrder $placeOrder): RedirectResponse
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('membership');
        $user = $request->user();
        $isFollowUp = $trip->orders()->where('user_id', $user->id)->exists();

        ['order' => $order, 'items' => $items] = $placeOrder->handle(
            $trip, $membership, $user,
            $request->tickets(), $request->busOnly(),
            $request->validated('contact_email'), $request->validated('contact_phone'),
            keepTogether: $request->boolean('keep_together'),
        );

        $hasRequests = $items->contains(fn (OrderItem $i) => $i->status === OrderItemStatus::Requested);
        $waitlisted = $items->filter(fn (OrderItem $i) => $i->status === OrderItemStatus::Waitlisted)->count();
        $reserved = $items->filter(fn (OrderItem $i) => $i->status === OrderItemStatus::Booked)->count();

        Mail::to($user->email)->queue(new OrderConfirmationMail(
            fanclubName: $fanclub->name,
            tripTitle: $trip->title(),
            orderNumber: $order->number,
            lines: PlaceOrder::itemLines($items),
            total: Money::format((int) $items->sum('price_cents')),
            isFollowUp: $isFollowUp,
            hasRequests: $hasRequests,
            hasWaitlist: $waitlisted > 0,
            orderUrl: route('fanclub.trips.show', ['trip' => $trip]).'#bestellung',
            hasReserved: $reserved > 0,
        ));

        $message = match (true) {
            $hasRequests => "Deine Ticketanfrage ist notiert (Bestellnummer {$order->number}). Du erhältst eine Zu- oder Absage.",
            $reserved === 0 => "Deine Bestellung ist eingegangen (Bestellnummer {$order->number}) und steht auf der Warteliste. Wird ein Platz frei, rückst du in der Reihenfolge der Bestellungen automatisch nach und bekommst eine E-Mail.",
            default => ($reserved === 1 ? 'Dein Platz ist' : "Deine {$reserved} Plätze sind")
                ." vorgemerkt (Bestellnummer {$order->number}) und werden mit der Zahlungsaufforderung bestätigt.",
        };
        if ($waitlisted > 0 && $reserved > 0) {
            $message .= " {$waitlisted} ".($waitlisted === 1 ? 'Ticket steht' : 'Tickets stehen').' auf der Warteliste.';
        }

        return redirect()->to(route('fanclub.trips.show', ['trip' => $trip]).'#bestellung')
            ->with('status', $message.' Eine Bestätigung ist per E-Mail unterwegs.');
    }

    /**
     * Change the e-mail for the digital ticket until the ticket is assigned (logged, flagged for the admin).
     */
    public function updateEmail(Request $request, Fanclub $fanclub, Trip $trip, OrderItem $item): RedirectResponse
    {
        $this->authorizeOwnItem($request, $trip, $item);

        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']], [], ['email' => 'E-Mail']);
        $email = mb_strtolower(trim($data['email']));

        if ($item->type !== OrderItemType::Ticket || ! $item->status->allowsEmailChange()) {
            throw ValidationException::withMessages(['item' => 'Die E-Mail-Adresse dieses Tickets kann nicht mehr geändert werden.']);
        }

        if ($email !== $item->email) {
            $old = $item->email;
            $item->update(['email' => $email, 'email_changed_at' => now()]);
            Audit::log('order_item.email_changed', $item, ['email' => ['from' => $old, 'to' => $email]]);
        }

        return back()->with('status', "E-Mail für das Ticket von {$item->fullName()} gespeichert.");
    }

    /**
     * Withdraw an open request/waitlist entry immediately, or ask the admin to take back a held item.
     */
    public function giveBack(Request $request, Fanclub $fanclub, Trip $trip, OrderItem $item): RedirectResponse
    {
        $this->authorizeOwnItem($request, $trip, $item);

        if (! $trip->isVisibleToMembers()) {
            throw ValidationException::withMessages(['item' => 'Die Fahrt ist vorbei.']);
        }

        $message = BookingLock::run($trip->fanclub_id, function () use ($item): string {
            $item = OrderItem::query()->findOrFail($item->id);

            if ($item->status->canBeWithdrawn()) {
                $from = $item->status;
                $item->update(['status' => OrderItemStatus::Withdrawn]);
                Audit::log('order_item.withdrawn', $item, ['status' => ['from' => $from->value, 'to' => OrderItemStatus::Withdrawn->value]]);

                return "Anfrage für {$item->fullName()} zurückgezogen.";
            }

            if ($item->status->canRequestReturn()) {
                $item->update(['status_before_return' => $item->status, 'status' => OrderItemStatus::ReturnRequested]);
                Audit::log('order_item.return_requested', $item);

                return "Abgabe für {$item->fullName()} beantragt. Der Vorstand bestätigt sie und regelt eine Erstattung direkt mit dir.";
            }

            throw ValidationException::withMessages(['item' => 'Dieses Ticket kann nicht mehr abgegeben werden.']);
        });

        return back()->with('status', $message);
    }

    private function authorizeOwnItem(Request $request, Trip $trip, OrderItem $item): void
    {
        abort_unless($item->trip_id === $trip->id && $item->order?->user_id === $request->user()->id, 404);
    }
}
