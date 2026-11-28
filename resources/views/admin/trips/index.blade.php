@php
    use App\Enums\BookingPhase;
@endphp
<x-layouts.app title="Fahrten">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl">Fahrten</h1>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('fanclub.admin.dashboard') }}" class="text-sm underline">Zurück zur Admin-Übersicht</a>
            <a href="{{ route('fanclub.admin.trips.create') }}" class="btn btn-primary">+ Neue Fahrt</a>
        </div>
    </div>

    @error('trip')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    @foreach (['Kommende Fahrten' => $upcoming, 'Vergangene Fahrten' => $past] as $heading => $trips)
        @if ($heading === 'Kommende Fahrten' || $trips->isNotEmpty())
            <section class="card mt-6">
                <h2 class="text-2xl">{{ $heading }}</h2>
                @forelse ($trips as $trip)
                    @php $phase = $trip->phase(); @endphp
                    <div class="grid gap-2 border-b border-zinc-200 py-3 last:border-0 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
                        <div>
                            <b>{{ $trip->opponent }}</b>
                            <span class="text-sm text-zinc-600">({{ $trip->venue->label() }})</span>
                            <span class="chip {{ $phase === BookingPhase::Draft ? 'bg-amber-50 text-amber-900' : '' }}">{{ $phase->label() }}</span>
                            <div class="text-sm text-zinc-600">
                                {{ $trip->match_date->isoFormat('dd, DD.MM.YYYY') }}{{ $trip->kickoffLabel() ? ', '.$trip->kickoffLabel().' Uhr' : ', Anstoß offen' }}
                                · {{ $trip->allocation_mode->shortLabel() }}
                                · {{ $trip->ticketQuota() }} Tickets · {{ $trip->busOnlySeats() }} Nur-Bus-Plätze
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('fanclub.admin.trips.orders', ['trip' => $trip]) }}" class="btn btn-dark btn-sm">Bestellungen</a>
                            <a href="{{ route('fanclub.admin.trips.edit', ['trip' => $trip]) }}" class="btn btn-sm">Bearbeiten</a>
                            <a href="{{ route('fanclub.trips.show', ['trip' => $trip]) }}" class="btn btn-sm">Ansicht für Mitglieder</a>
                        </div>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-zinc-600">Noch keine Fahrten angelegt.</p>
                @endforelse
            </section>
        @endif
    @endforeach

    <p class="mt-6 text-sm text-zinc-600">
        Vorgaben für neue Fahrten (Ticketkategorien) änderst du unter
        <a href="{{ route('fanclub.admin.settings.edit') }}" class="underline">Einstellungen</a>.
    </p>
</x-layouts.app>
