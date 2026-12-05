<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Mail\PaymentReceivedMail;
use App\Models\Fanclub;
use App\Models\OrderItem;
use App\Models\PaymentRequest;
use App\Support\Audit;
use App\Support\BookingLock;
use App\Support\Money;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Treasurer ("Kassenwart") records an incoming payment per payment request (reference, e.g. 2026-0042-2),
 * or takes it back as long as no ticket of the request has been assigned.
 */
final class RecordPayment
{
    public function markPaid(Fanclub $fanclub, PaymentRequest $request): void
    {
        $mail = BookingLock::run($fanclub->id, function () use ($fanclub, $request): ?array {
            $request = PaymentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($request->isPaid()) {
                throw ValidationException::withMessages(['payment' => "{$request->reference} ist schon als bezahlt vermerkt."]);
            }

            return $this->applyPaid($fanclub, $request);
        });

        if ($mail !== null) {
            Mail::to($mail['to'])->queue($mail['mail']);
        }
    }

    /**
     * Must run inside BookingLock. Returns the confirmation mail for the buyer (queued by the caller after commit).
     *
     * @return array{to: string, mail: PaymentReceivedMail}|null
     */
    public function applyPaid(Fanclub $fanclub, PaymentRequest $request): ?array
    {
        $items = OrderItem::query()->where('payment_request_id', $request->id)->get();
        $pending = $items->filter(fn (OrderItem $i) => $i->status === OrderItemStatus::PaymentPending);

        OrderItem::query()->whereIn('id', $pending->pluck('id'))->update(['status' => OrderItemStatus::Paid]);
        // A return requested before the money arrived falls back to "paid" if the admin rejects the return.
        OrderItem::query()->where('payment_request_id', $request->id)
            ->where('status', OrderItemStatus::ReturnRequested)
            ->where('status_before_return', OrderItemStatus::PaymentPending)
            ->update(['status_before_return' => OrderItemStatus::Paid]);

        $request->update(['paid_at' => now()]);

        $order = $request->order()->with(['user', 'trip'])->firstOrFail();
        Audit::log('order.paid', $order, [
            'reference' => $request->reference,
            'amount_cents' => $request->amount_cents,
            'items' => $pending->count(),
        ]);

        if (! $order->user) {
            return null;
        }

        return ['to' => $order->user->email, 'mail' => new PaymentReceivedMail(
            fanclubName: $fanclub->name,
            tripTitle: $order->trip->title(),
            orderNumber: $request->reference,
            amount: Money::format($request->amount_cents),
            orderUrl: route('fanclub.trips.show', ['fanclub' => $fanclub->slug, 'trip' => $order->trip_id]).'#bestellung',
        )];
    }

    public function revert(Fanclub $fanclub, PaymentRequest $request): void
    {
        BookingLock::run($fanclub->id, function () use ($request): void {
            $request = PaymentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $request->isPaid()) {
                throw ValidationException::withMessages(['payment' => "{$request->reference} ist nicht als bezahlt vermerkt."]);
            }

            $assigned = OrderItem::query()->where('payment_request_id', $request->id)
                ->where(fn ($q) => $q->where('status', OrderItemStatus::Assigned)
                    ->orWhere('status_before_return', OrderItemStatus::Assigned))
                ->exists();
            if ($assigned) {
                throw ValidationException::withMessages(['payment' => "{$request->reference}: Tickets sind schon zugewiesen, die Zahlung lässt sich nicht mehr zurücknehmen."]);
            }

            $paid = OrderItem::query()->where('payment_request_id', $request->id)
                ->where('status', OrderItemStatus::Paid)->pluck('id');
            OrderItem::query()->whereIn('id', $paid)->update(['status' => OrderItemStatus::PaymentPending]);
            OrderItem::query()->where('payment_request_id', $request->id)
                ->where('status', OrderItemStatus::ReturnRequested)
                ->where('status_before_return', OrderItemStatus::Paid)
                ->update(['status_before_return' => OrderItemStatus::PaymentPending]);

            $request->update(['paid_at' => null]);

            Audit::log('order.payment_reverted', $request->order, [
                'reference' => $request->reference,
                'amount_cents' => $request->amount_cents,
                'items' => $paid->count(),
            ]);
        });
    }
}
