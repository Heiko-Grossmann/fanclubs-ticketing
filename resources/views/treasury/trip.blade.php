@php
    $filter = request('zeige', 'offen');
    $shown = $filter === 'alle' ? $orders : $orders->filter(fn ($o) => $o->paymentState() !== 'paid');
@endphp
<x-layouts.app :title="'Kasse · '.$trip->opponent">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-4xl">Kasse · {{ $trip->opponent }}</h1>
            <p class="mt-1 text-sm text-zinc-600">{{ $trip->match_date->isoFormat('dd, DD.MM.YYYY') }}</p>
        </div>
        <a href="{{ route('fanclub.treasury.index') }}" class="text-sm underline">Alle Fahrten</a>
    </div>

    @error('payment')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    <p class="mt-4 text-sm text-zinc-600">
        Klick auf das Euro-Zeichen vermerkt den Zahlungseingang (grau = offen, grün = bezahlt); der Besteller bekommt eine Bestätigung.
        Zurücknehmen geht, solange die Tickets noch nicht zugewiesen sind.
    </p>

    <div class="mt-4 flex gap-2 text-sm">
        <a href="{{ request()->fullUrlWithQuery(['zeige' => 'offen']) }}" class="btn btn-sm {{ $filter !== 'alle' ? 'btn-dark' : '' }}">Offen ({{ $orders->filter(fn ($o) => $o->paymentState() !== 'paid')->count() }})</a>
        <a href="{{ request()->fullUrlWithQuery(['zeige' => 'alle']) }}" class="btn btn-sm {{ $filter === 'alle' ? 'btn-dark' : '' }}">Alle ({{ $orders->count() }})</a>
    </div>

    @forelse ($shown as $order)
        <article class="card mt-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span><b>{{ $order->number }}</b> · {{ $order->user?->full_name ?? 'Konto gelöscht' }}</span>
                <x-payment-state :order="$order" />
            </div>
            <div class="mt-3 grid gap-2 rounded-xl bg-chalk px-4 py-3 text-sm">
                @foreach ($order->paymentRequests as $pr)
                    <x-payment-row :payment="$pr" :editable="true" />
                @endforeach
            </div>
        </article>
    @empty
        <div class="card mt-3"><p class="text-sm text-zinc-600">{{ $orders->isEmpty() ? 'Für diese Fahrt gibt es noch keine Zahlungsaufforderungen.' : 'Alle Zahlungen sind eingegangen.' }}</p></div>
    @endforelse

    <div class="mt-6">@include('treasury.partials.bank')</div>
</x-layouts.app>
