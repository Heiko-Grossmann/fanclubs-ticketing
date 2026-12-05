@props(['order'])
@php
    /** @var \App\Models\Order $order */
    $state = $order->paymentState();
    [$text, $class] = match ($state) {
        'paid' => ['bezahlt', 'bg-green-50 text-green-800'],
        'partial' => ['teilweise bezahlt', 'bg-amber-50 text-amber-900'],
        'open' => ['Zahlung offen', ''],
        default => [null, ''],
    };
@endphp
@if ($text)
    <span class="chip {{ $class }}" title="Zahlungseingang über alle Zahlungsaufforderungen der Bestellung"><span aria-hidden="true">€</span> {{ $text }}</span>
@endif
