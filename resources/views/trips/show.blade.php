@php
    use App\Enums\AdvanceAccess;
    use App\Enums\BookingPhase;
    use App\Support\Money;
    /** @var \App\Models\Trip $trip */
    /** @var \App\Models\Membership $membership */
    /** @var BookingPhase $phase */
    $access = $membership->advance_access;
    $isGuest = ! $membership->is_club_member;
    $opensForAdvance = ! $isGuest && $opensAt !== null && $access !== AdvanceAccess::None && $trip->hasAdvanceBooking()
        && $opensAt->equalTo($trip->advance_booking_from);
    $limit = $trip->advance_limit;
@endphp
<x-layouts.app :title="$trip->opponent">
    <a href="{{ route('fanclub.home') }}" class="text-sm underline">Alle Fahrten</a>

    @if ($isPreview)
        <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Vorschau für Admins: Diese Fahrt ist {{ $phase === BookingPhase::Draft ? 'ein Entwurf' : 'vorbei' }} und für Mitglieder nicht sichtbar.
            <a href="{{ route('fanclub.admin.trips.edit', ['trip' => $trip]) }}" class="underline">Bearbeiten</a>
        </p>
    @endif

    <article class="mt-4 grid overflow-hidden rounded-2xl md:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
        <div class="bg-brand px-6 py-5 text-white">
            <div class="text-sm opacity-80">{{ $trip->venue->tripLabel() }} · {{ $trip->allocation_mode->memberHint() }}</div>
            <h1 class="mt-1 mb-2 text-5xl">{{ $trip->opponent }}</h1>
            <div class="font-display text-xl font-semibold">
                {{ $trip->match_date->isoFormat('dd, DD.MM.YYYY') }} ·
                {{ $trip->kickoffLabel() ? 'Anstoß '.$trip->kickoffLabel().' Uhr' : 'Anstoßzeit noch offen' }}
            </div>
            @if ($trip->meeting_point)
                <p class="mt-2 text-sm opacity-90">{{ $trip->meeting_point }}</p>
            @endif
            <p class="mt-3"><span class="chip bg-white text-brand">{{ $phase->label() }}</span></p>
        </div>
        <div class="grid content-start gap-1 rounded-b-2xl border-2 border-dashed border-zinc-200 bg-white px-5 py-4 md:rounded-r-2xl md:rounded-bl-none">
            <h2 class="text-lg">Preise inkl. Busfahrt</h2>
            @foreach ($trip->categories as $category)
                <div class="flex justify-between gap-3 border-b border-zinc-200 py-1.5 text-sm">
                    <span>{{ $category->name }}<small class="block text-zinc-600">
                        {{ $trip->allocation_mode === \App\Enums\AllocationMode::Quota && $phase !== BookingPhase::Draft
                            ? ($hidesAdvance ? $category->quantity : $occupancy->free($category)).' von '.$category->quantity.' frei'
                            : $category->quantity.' Tickets im Kontingent' }}
                    </small></span>
                    <b class="whitespace-nowrap tabular-nums">{{ Money::format($category->totalPriceCents($trip)) }}</b>
                </div>
            @endforeach
            @if ($trip->busOnlySeats() > 0)
                <div class="flex justify-between gap-3 py-1.5 text-sm">
                    <span>Busplatz ohne Ticket<small class="block text-zinc-600">{{ $occupancy->freeBusOnly() }} von {{ $trip->busOnlySeats() }} frei</small></span>
                    <b class="whitespace-nowrap tabular-nums">{{ Money::format($trip->bus_price_cents) }}</b>
                </div>
            @endif
            @if ($trip->non_member_surcharge_cents > 0)
                <p class="pt-1 text-xs text-zinc-600">Nichtmitglieder zahlen für die Busfahrt {{ Money::format($trip->non_member_surcharge_cents) }} mehr.</p>
            @endif
        </div>
    </article>

    @if ($phase !== BookingPhase::Draft)
        <x-trip-phase-track :trip="$trip" :phase="$phase" :show-advance="$membership->hasAdvanceAccess()" />
    @endif

    @if ($order)
        @include('trips.partials.order')
    @endif

    @if ($supportPreview ?? false)
        <p class="mt-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Vorschau im Support: So sehen Mitglieder diese Fahrt. Buchen ist hier nicht möglich; Bestellungen findest du im Admin-Bereich.
            @if ($phase !== BookingPhase::Draft)
                <a href="{{ route('fanclub.admin.trips.orders', ['trip' => $trip]) }}" class="underline">Bestellungen dieser Fahrt</a>
            @endif
        </p>
    @elseif ($booking)
        @include('trips.partials.booking-form')
    @else
        @php
            // Entitled members who used their advance limit wait for the regular booking start.
            $nextAt = $opensAt ?? ($phase === BookingPhase::Advance && ! $isGuest ? $trip->booking_from : null);
        @endphp
        <section class="card mt-6">
            @if ($phase === BookingPhase::Closed)
                <h2 class="text-2xl">Buchung geschlossen</h2>
                <p class="mt-1 text-zinc-600">Seit {{ $trip->booking_until->isoFormat('dd DD.MM. HH:mm') }} Uhr sind keine Buchungen mehr möglich.</p>
            @elseif ($isGuest && $nextAt === null && $phase !== BookingPhase::Open)
                <h2 class="text-2xl">Buchung für Nichtmitglieder</h2>
                <p class="mt-1 text-zinc-600">
                    Zuerst buchen die Mitglieder des Fanclubs. Sobald der Vorstand die Restplätze freigibt, kannst du hier buchen.
                </p>
            @elseif ($nextAt !== null)
                <div class="grid gap-x-6 gap-y-2 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-center">
                    <div>
                        <div class="text-sm text-zinc-600">{{ $opensForAdvance ? 'Vorabbuchung öffnet in' : ($opensAt === null ? 'Weitere Tickets ab Buchungsstart in' : 'Buchung öffnet in') }}</div>
                        <x-countdown :to="$nextAt" class="font-display text-4xl font-bold whitespace-nowrap text-accent-ink" />
                    </div>
                    <div>
                        <b>{{ $nextAt->isoFormat('dddd, DD.MM.YYYY, HH:mm') }} Uhr</b>
                        <p class="mt-1 text-sm text-zinc-600">
                            @if ($opensForAdvance)
                                Als {{ $access->label() }} kannst du ab diesem Zeitpunkt vorab buchen (max. {{ $limit }} {{ $limit === 1 ? 'Ticket' : 'Tickets' }} für Mitglieder).
                            @elseif ($isGuest)
                                Zuerst buchen die Mitglieder des Fanclubs. Ab diesem Zeitpunkt sind die Restplätze auch für Nichtmitglieder buchbar.
                            @else
                                Alle Mitglieder erhalten gleichzeitig Zugriff. Tipp: Melde dich schon vorher an; deine Anmeldung bleibt 30 Tage gültig, so verlierst du keine Zeit mit dem Login-Code.
                            @endif
                        </p>
                    </div>
                </div>
            @elseif ($phase->acceptsBookings())
                <h2 class="text-2xl">Keine weitere Buchung möglich</h2>
                <p class="mt-1 text-zinc-600">
                    {{ $order && $order->activeTicketCount() >= \App\Actions\PlaceOrder::MAX_TICKETS
                        ? 'Du hast die Höchstzahl von 10 Tickets für diese Fahrt erreicht. Mehr nur auf Anfrage beim Vorstand.'
                        : 'Diese Fahrt ist ausgebucht.' }}
                </p>
            @endif
        </section>
    @endif
</x-layouts.app>
