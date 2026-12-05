@props(['payment', 'editable' => false])
@php
    /** @var \App\Models\PaymentRequest $payment */
@endphp
<div class="flex flex-wrap items-center justify-between gap-2">
    <span class="flex items-center gap-2">
        <x-payment-toggle :payment="$payment" :editable="$editable" />
        <span>Zahlungsaufforderung <b>{{ $payment->reference }}</b> vom {{ $payment->sent_at->isoFormat('DD.MM.') }}, fällig {{ $payment->due_on->isoFormat('DD.MM.YYYY') }}</span>
    </span>
    <span>
        <b class="tabular-nums">{{ \App\Support\Money::format($payment->amount_cents) }}</b>
        @if ($payment->isPaid())
            <span class="chip bg-green-50 text-green-800">bezahlt {{ $payment->paid_at->isoFormat('DD.MM.') }}</span>
        @elseif ($payment->due_on->lt(today()))
            <span class="chip bg-red-50 text-red-800">überfällig</span>
        @else
            <span class="chip">offen</span>
        @endif
    </span>
</div>
