@props(['payment', 'editable' => false])
@php
    /** @var \App\Models\PaymentRequest $payment */
    $paid = $payment->isPaid();
    $label = $paid
        ? "{$payment->reference} bezahlt am {$payment->paid_at->isoFormat('DD.MM.YYYY')}"
        : "{$payment->reference} offen";
    $class = 'inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-base font-bold '
        .($paid ? 'bg-green-600 text-white' : 'bg-zinc-200 text-zinc-500');
@endphp
@if ($editable)
    <form method="POST" class="inline-flex"
          action="{{ $paid ? route('fanclub.treasury.payments.revert', ['payment' => $payment]) : route('fanclub.treasury.payments.paid', ['payment' => $payment]) }}"
          @if ($paid)
              data-confirm="Zahlungseingang für {{ $payment->reference }} zurücknehmen? Die Positionen stehen dann wieder auf „Zahlung offen“. Die Zahlungsbestätigung hat der Besteller schon bekommen."
              data-confirm-ok="Zurücknehmen" data-confirm-danger
          @else
              data-confirm="Zahlungseingang für {{ $payment->reference }} über {{ \App\Support\Money::format($payment->amount_cents) }} vermerken? Der Besteller bekommt eine Bestätigung."
              data-confirm-ok="Als bezahlt vermerken"
          @endif>
        @csrf
        @if ($paid) @method('DELETE') @endif
        <button type="submit" class="{{ $class }} hover:ring-2 hover:ring-zinc-400" title="{{ $label }} – {{ $paid ? 'Klick nimmt den Zahlungseingang zurück' : 'Klick vermerkt den Zahlungseingang' }}" aria-label="{{ $label }}">€</button>
    </form>
@else
    <span class="{{ $class }}" title="{{ $label }}" role="img" aria-label="{{ $label }}">€</span>
@endif
