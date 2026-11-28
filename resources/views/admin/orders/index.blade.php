@php
    use App\Enums\AllocationMode;
    use App\Enums\OrderItemStatus;
    use App\Enums\OrderItemType;
    use App\Support\Money;
    /** @var \App\Models\Trip $trip */
    /** @var \App\Support\TripOccupancy $occupancy */
    $isRequestMode = $trip->allocation_mode === AllocationMode::Request;
    $actionButton = fn (string $action, string $label, string $class = 'btn btn-sm') => ['action' => $action, 'label' => $label, 'class' => $class];
@endphp
<x-layouts.app :title="'Bestellungen · '.$trip->opponent">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-4xl">Bestellungen · {{ $trip->opponent }}</h1>
            <p class="mt-1 text-sm text-zinc-600">
                {{ $trip->match_date->isoFormat('dd, DD.MM.YYYY') }} · {{ $trip->allocation_mode->shortLabel() }}
                · <span class="chip">{{ $trip->phase()->label() }}</span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('fanclub.admin.trips.edit', ['trip' => $trip]) }}" class="text-sm underline">Fahrt bearbeiten</a>
            <a href="{{ route('fanclub.admin.trips.index') }}" class="text-sm underline">Alle Fahrten</a>
        </div>
    </div>

    @error('item')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    <section class="card mt-6">
        <h2 class="text-2xl">Belegung</h2>
        <div class="mt-3 grid gap-2 text-sm">
            @foreach ($trip->categories as $category)
                @php
                    $held = $occupancy->held($category);
                    $share = $category->quantity > 0 ? min(100, round($held / $category->quantity * 100)) : 0;
                @endphp
                <div class="grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,16rem)] sm:items-center">
                    <b>{{ $category->name }}</b>
                    <div class="h-4 overflow-hidden rounded bg-chalk" role="img" aria-label="{{ $held }} von {{ $category->quantity }} vergeben">
                        <div class="h-full bg-brand" style="width: {{ $share }}%"></div>
                    </div>
                    <span class="text-zinc-600">
                        {{ $held }} / {{ $category->quantity }} vergeben · {{ $occupancy->free($category) }} frei
                        @if ($occupancy->requested($category)) · {{ $occupancy->requested($category) }} Wünsche offen @endif
                        @if ($occupancy->waitlisted($category)) · {{ $occupancy->waitlisted($category) }} Warteliste @endif
                    </span>
                </div>
            @endforeach
            <div class="grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,16rem)] sm:items-center">
                <b>Nur Bus</b>
                @php $busShare = $trip->busOnlySeats() > 0 ? min(100, round($occupancy->heldBusOnly() / $trip->busOnlySeats() * 100)) : 0; @endphp
                <div class="h-4 overflow-hidden rounded bg-chalk"><div class="h-full bg-accent" style="width: {{ $busShare }}%"></div></div>
                <span class="text-zinc-600">{{ $occupancy->heldBusOnly() }} / {{ $trip->busOnlySeats() }} vergeben · Bus gesamt {{ $trip->bus_seats }}</span>
            </div>
        </div>
    </section>

    <p class="mt-6 text-sm text-zinc-600">{{ $orders->count() }} {{ $orders->count() === 1 ? 'Bestellung' : 'Bestellungen' }}. Prüfung, Zahlung, Filter und Exporte folgen.</p>

    @forelse ($orders as $order)
        <article class="card mt-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <b>{{ $order->number }}</b> · {{ $order->user?->full_name ?? 'Konto gelöscht' }}
                    <div class="text-sm break-all text-zinc-600">
                        {{ $order->created_at->isoFormat('dd DD.MM. HH:mm') }}
                        @if ($order->user) · {{ $order->user->email }} @endif
                        @if ($order->contact_email) · Kontakt {{ $order->contact_email }} @endif
                        @if ($order->contact_phone) · {{ $order->contact_phone }} @endif
                    </div>
                </div>
                <b class="tabular-nums">{{ Money::format($order->openTotalCents()) }}</b>
            </div>

            <div class="mt-3 divide-y divide-zinc-200">
                @foreach ($order->items as $item)
                    @php
                        $actions = [];
                        if (in_array($item->status, [OrderItemStatus::Requested, OrderItemStatus::Waitlisted], true)) {
                            $actions[] = $actionButton('allocate', $isRequestMode ? 'Zuteilen' : 'Nachrücken', 'btn btn-dark btn-sm');
                            if ($item->status === OrderItemStatus::Requested) {
                                $actions[] = $actionButton('waitlist', 'Warteliste');
                            }
                            $actions[] = $actionButton('reject', 'Ablehnen');
                        }
                        if ($item->status === OrderItemStatus::ReturnRequested) {
                            $actions[] = $actionButton('confirm_return', 'Abgabe bestätigen', 'btn btn-dark btn-sm');
                            $actions[] = $actionButton('decline_return', 'Abgabe ablehnen');
                        }
                    @endphp
                    <div class="grid gap-2 py-2 text-sm md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1.4fr)_auto_auto] md:items-center">
                        <div>
                            <b>{{ $item->fullName() }}</b>
                            @unless ($item->is_member) <span class="chip">Nichtmitglied</span> @endunless
                        </div>
                        <div>{{ $item->type === OrderItemType::BusOnly ? 'Nur Bus' : $item->category?->name }}</div>
                        <div class="break-all">
                            {{ $item->email ?? '–' }}
                            @if ($item->email_changed_at) <span class="text-xs font-semibold text-amber-800">geändert {{ $item->email_changed_at->isoFormat('DD.MM. HH:mm') }}</span> @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="tabular-nums">{{ Money::format($item->price_cents) }}</span>
                            <span class="chip {{ $item->status->chipClass() }}">{{ $item->status->label() }}</span>
                        </div>
                        <div class="flex flex-wrap gap-1 md:justify-end">
                            @foreach ($actions as $a)
                                <form method="POST" action="{{ route('fanclub.admin.trips.items.update', ['trip' => $trip, 'item' => $item]) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="action" value="{{ $a['action'] }}">
                                    <button type="submit" class="{{ $a['class'] }}">{{ $a['label'] }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </article>
    @empty
        <div class="card mt-3"><p class="text-sm text-zinc-600">Noch keine Bestellungen.</p></div>
    @endforelse
</x-layouts.app>
