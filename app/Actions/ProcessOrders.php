<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Enums\OrderReviewStatus;
use App\Mail\OrderMessageMail;
use App\Mail\PaymentReceivedMail;
use App\Mail\PaymentRequestMail;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentRequest;
use App\Models\Trip;
use App\Support\Audit;
use App\Support\BookingLock;
use App\Support\Iban;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Admin actions on one or many orders of a trip (bulk actions in the order overview).
 *
 * Flow: valid → payment request (booked/allocated → payment_pending) → paid → assigned.
 * Orders that do not fit an action are skipped and counted, never changed halfway.
 */
final class ProcessOrders
{
    public const ACTIONS = ['validate', 'request_payment', 'mark_paid', 'mark_assigned', 'confirm_returns', 'decline', 'message'];

    /** @var list<array{to: string, mail: Mailable}> */
    private array $mails = [];

    /** Order numbers that were processed, but whose mail could not be sent (account deleted). @var list<string> */
    private array $withoutMail = [];

    /**
     * @param  list<int>  $orderIds
     * @param  array{due_on?: CarbonInterface, subject?: string, body?: string}  $options
     * @return array{done: int, skipped: int, notes: list<string>, without_mail: list<string>, promoted?: int}
     */
    public function handle(Fanclub $fanclub, Trip $trip, string $action, array $orderIds, array $options = []): array
    {
        $this->mails = [];
        $this->withoutMail = [];

        $bank = null;
        if ($action === 'request_payment') {
            $bank = $fanclub->bankAccount()
                ?? throw ValidationException::withMessages(['orders' => 'Bitte hinterlege zuerst die Bankverbindung des Fanclubs unter Einstellungen.']);
        }

        $result = BookingLock::run($fanclub->id, function () use ($fanclub, $trip, $action, $orderIds, $options, $bank): array {
            $orders = Order::query()
                ->where('trip_id', $trip->id)
                ->whereIn('id', $orderIds)
                ->with(['user', 'items.category', 'paymentRequests'])
                ->orderBy('sequence')
                ->get();

            $done = 0;
            $notes = [];

            foreach ($orders as $order) {
                $note = match ($action) {
                    'validate' => $this->validate($order),
                    'request_payment' => $this->requestPayment($fanclub, $trip, $order, $options['due_on'], $bank),
                    'mark_paid' => $this->markPaid($fanclub, $trip, $order),
                    'mark_assigned' => $this->transition($order, [OrderItemStatus::Paid], OrderItemStatus::Assigned, 'order.assigned', 'nichts bezahlt'),
                    'confirm_returns' => $this->confirmReturns($order),
                    'decline' => $this->decline($fanclub, $trip, $order, $options['subject'], $options['body']),
                    'message' => $this->message($fanclub, $trip, $order, $options['subject'], $options['body']),
                };

                if ($note === null) {
                    $done++;
                } else {
                    $notes[] = "{$order->number}: {$note}";
                }
            }

            // Returned seats go to the waitlist first.
            $promoted = $action === 'confirm_returns' && $done > 0 ? app(PromoteWaitlist::class)->handle($trip) : 0;

            return ['done' => $done, 'skipped' => count($notes), 'notes' => $notes, 'without_mail' => $this->withoutMail, 'promoted' => $promoted];
        });

        foreach ($this->mails as $mail) {
            Mail::to($mail['to'])->queue($mail['mail']);
        }

        return $result;
    }

    private function validate(Order $order): ?string
    {
        if ($order->review_status === OrderReviewStatus::Valid) {
            return 'schon gültig';
        }

        $order->update(['review_status' => OrderReviewStatus::Valid, 'reviewed_at' => now(), 'reviewed_by' => auth()->id()]);
        Audit::log('order.validated', $order);

        return null;
    }

    /**
     * @param  array{holder: string, iban: string, bic: string|null}  $bank
     */
    private function requestPayment(Fanclub $fanclub, Trip $trip, Order $order, CarbonInterface $dueOn, array $bank): ?string
    {
        if ($order->review_status !== OrderReviewStatus::Valid) {
            return 'noch nicht als gültig markiert';
        }

        $items = $order->items->filter(fn (OrderItem $i) => in_array($i->status, [OrderItemStatus::Booked, OrderItemStatus::Allocated], true));
        if ($items->isEmpty()) {
            return 'keine offenen Plätze ohne Zahlungsaufforderung';
        }

        $count = $order->paymentRequests->count();
        $request = PaymentRequest::create([
            'order_id' => $order->id,
            'reference' => $count === 0 ? $order->number : "{$order->number}-".($count + 1),
            'amount_cents' => (int) $items->sum('price_cents'),
            'due_on' => $dueOn->toDateString(),
            'sent_at' => now(),
            'created_by' => auth()->id(),
        ]);

        OrderItem::query()->whereIn('id', $items->pluck('id'))
            ->update(['status' => OrderItemStatus::PaymentPending, 'payment_request_id' => $request->id]);

        Audit::log('order.payment_requested', $order, [
            'reference' => $request->reference,
            'amount_cents' => $request->amount_cents,
            'due_on' => $request->due_on->toDateString(),
            'items' => $items->count(),
        ]);

        if (! $order->user) {
            $this->withoutMail[] = $order->number;
        } else {
            $this->mails[] = ['to' => $order->user->email, 'mail' => new PaymentRequestMail(
                fanclubName: $fanclub->name,
                tripTitle: $trip->title(),
                reference: $request->reference,
                amountCents: $request->amount_cents,
                dueDate: $request->due_on->isoFormat('dd, DD.MM.YYYY'),
                holder: $bank['holder'],
                iban: $bank['iban'],
                bic: $bank['bic'],
                lines: PlaceOrder::itemLines($items->map(fn (OrderItem $i) => $i->setAttribute('status', OrderItemStatus::PaymentPending))),
                orderUrl: route('fanclub.trips.show', ['fanclub' => $fanclub->slug, 'trip' => $trip->id]).'#bestellung',
            )];
        }

        return null;
    }

    private function markPaid(Fanclub $fanclub, Trip $trip, Order $order): ?string
    {
        $items = $order->items->filter(fn (OrderItem $i) => $i->status === OrderItemStatus::PaymentPending);
        if ($items->isEmpty()) {
            return 'keine offene Zahlung';
        }

        OrderItem::query()->whereIn('id', $items->pluck('id'))->update(['status' => OrderItemStatus::Paid]);

        // A request counts as paid once none of its items still waits for money.
        foreach ($order->paymentRequests->whereNull('paid_at') as $request) {
            $stillOpen = OrderItem::query()->where('payment_request_id', $request->id)
                ->where('status', OrderItemStatus::PaymentPending)->exists();
            if (! $stillOpen) {
                $request->update(['paid_at' => now()]);
            }
        }

        $amount = (int) $items->sum('price_cents');
        Audit::log('order.paid', $order, ['amount_cents' => $amount, 'items' => $items->count()]);

        if (! $order->user) {
            $this->withoutMail[] = $order->number;
        } else {
            $this->mails[] = ['to' => $order->user->email, 'mail' => new PaymentReceivedMail(
                fanclubName: $fanclub->name,
                tripTitle: $trip->title(),
                orderNumber: $order->number,
                amount: Money::format($amount),
                orderUrl: route('fanclub.trips.show', ['fanclub' => $fanclub->slug, 'trip' => $trip->id]).'#bestellung',
            )];
        }

        return null;
    }

    /**
     * @param  list<OrderItemStatus>  $from
     */
    private function transition(Order $order, array $from, OrderItemStatus $to, string $auditAction, string $skipNote): ?string
    {
        $items = $order->items->filter(fn (OrderItem $i) => in_array($i->status, $from, true));
        if ($items->isEmpty()) {
            return $skipNote;
        }

        OrderItem::query()->whereIn('id', $items->pluck('id'))->update(['status' => $to]);
        Audit::log($auditAction, $order, ['items' => $items->count()]);

        return null;
    }

    private function confirmReturns(Order $order): ?string
    {
        $items = $order->items->filter(fn (OrderItem $i) => $i->status === OrderItemStatus::ReturnRequested);
        if ($items->isEmpty()) {
            return 'keine Abgabe beantragt';
        }

        foreach ($items as $item) {
            $item->update(['status' => OrderItemStatus::Returned, 'status_before_return' => null]);
            Audit::log('order_item.confirm_return', $item, ['status' => ['from' => 'return_requested', 'to' => 'returned']]);
        }

        return null;
    }

    /**
     * "Absage senden": all open requests and waitlisted tickets of the order become rejected; the member gets a mail
     * with the given text and the affected tickets.
     */
    private function decline(Fanclub $fanclub, Trip $trip, Order $order, string $subject, string $body): ?string
    {
        $items = $order->items->filter(fn (OrderItem $i) => in_array($i->status, [OrderItemStatus::Requested, OrderItemStatus::Waitlisted], true));
        if ($items->isEmpty()) {
            return 'keine offenen Anfragen oder Warteliste';
        }

        OrderItem::query()->whereIn('id', $items->pluck('id'))->update(['status' => OrderItemStatus::Rejected]);
        Audit::log('order.declined', $order, ['items' => $items->count(), 'subject' => $subject]);

        if (! $order->user) {
            $this->withoutMail[] = $order->number;

            return null;
        }

        $lines = $items->map(fn (OrderItem $i) => "- {$i->fullName()} – {$i->description()}")->implode("\n");
        $this->mails[] = ['to' => $order->user->email, 'mail' => new OrderMessageMail(
            fanclubName: $fanclub->name,
            tripTitle: $trip->title(),
            orderNumber: $order->number,
            subjectLine: $subject,
            body: rtrim($body)."\n\n".($items->count() === 1 ? 'Betroffenes Ticket' : 'Betroffene Tickets').":\n{$lines}",
            orderUrl: route('fanclub.trips.show', ['fanclub' => $fanclub->slug, 'trip' => $trip->id]).'#bestellung',
        )];

        return null;
    }

    private function message(Fanclub $fanclub, Trip $trip, Order $order, string $subject, string $body): ?string
    {
        if (! $order->user) {
            return 'Konto gelöscht, keine E-Mail-Adresse';
        }

        $this->mails[] = ['to' => $order->user->email, 'mail' => new OrderMessageMail(
            fanclubName: $fanclub->name,
            tripTitle: $trip->title(),
            orderNumber: $order->number,
            subjectLine: $subject,
            body: $body,
            orderUrl: route('fanclub.trips.show', ['fanclub' => $fanclub->slug, 'trip' => $trip->id]).'#bestellung',
        )];
        Audit::log('order.message_sent', $order, ['subject' => $subject]);

        return null;
    }
}
