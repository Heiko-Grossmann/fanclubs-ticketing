<?php

namespace App\Http\Controllers;

use App\Actions\RecordPayment;
use App\Enums\TripStatus;
use App\Models\Fanclub;
use App\Models\Order;
use App\Models\PaymentRequest;
use App\Models\Trip;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Treasurer ("Kassenwart") area: bank details read-only, payment requests per trip and recording incoming payments.
 * Everything else (bank details, sending payment requests, assigning) stays with the admins.
 */
class TreasuryController extends Controller
{
    public function index(Fanclub $fanclub): View
    {
        $stats = PaymentRequest::query()
            ->join('orders', 'orders.id', '=', 'payment_requests.order_id')
            ->selectRaw('orders.trip_id, count(*) as total, sum(payment_requests.paid_at is null) as open, '
                .'sum(case when payment_requests.paid_at is null then payment_requests.amount_cents else 0 end) as open_cents')
            ->groupBy('orders.trip_id')
            ->get()
            ->keyBy('trip_id');

        $trips = Trip::query()
            ->where(fn ($q) => $q->whereIn('id', $stats->keys())
                ->orWhere(fn ($q) => $q->where('status', '!=', TripStatus::Draft)->whereDate('match_date', '>=', today())))
            ->orderByDesc('match_date')
            ->get();

        return view('treasury.index', [
            'bank' => $fanclub->bankAccount(),
            'trips' => $trips,
            'stats' => $stats,
        ]);
    }

    public function trip(Fanclub $fanclub, Trip $trip): View
    {
        $orders = Order::query()
            ->where('trip_id', $trip->id)
            ->whereHas('paymentRequests')
            ->with(['user', 'paymentRequests'])
            ->orderBy('sequence')
            ->get();

        return view('treasury.trip', [
            'trip' => $trip,
            'orders' => $orders,
            'bank' => $fanclub->bankAccount(),
        ]);
    }

    public function markPaid(Fanclub $fanclub, PaymentRequest $payment, RecordPayment $record): RedirectResponse
    {
        $record->markPaid($fanclub, $payment);

        return back()->with('status', "{$payment->reference}: Zahlung über ".Money::format($payment->amount_cents).' vermerkt, Bestätigung an den Besteller unterwegs.');
    }

    public function revert(Fanclub $fanclub, PaymentRequest $payment, RecordPayment $record): RedirectResponse
    {
        $record->revert($fanclub, $payment);

        return back()->with('status', "{$payment->reference}: Zahlungseingang zurückgenommen, wieder offen.");
    }
}
