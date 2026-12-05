<x-layouts.app title="Kasse">
    <h1 class="text-4xl">Kasse · {{ $fanclub->name }}</h1>
    <p class="mt-1 text-sm text-zinc-600">
        Hier vermerkst du als Kassenwart die Zahlungseingänge je Zahlungsaufforderung (Verwendungszweck).
        Zahlungsaufforderungen verschicken die Fanclub-Admins.
    </p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="card">
            <h2 class="text-2xl">Fahrten</h2>
            <div class="mt-3 divide-y divide-zinc-200 text-sm">
                @forelse ($trips as $trip)
                    @php $s = $stats->get($trip->id); @endphp
                    <a href="{{ route('fanclub.treasury.trip', ['trip' => $trip]) }}" class="flex flex-wrap items-center justify-between gap-2 py-3 hover:bg-chalk">
                        <span><b>{{ $trip->opponent }}</b> · {{ $trip->match_date->isoFormat('dd, DD.MM.YYYY') }}</span>
                        <span class="flex items-center gap-2">
                            @if ($s === null)
                                <span class="text-zinc-600">noch keine Zahlungsaufforderung</span>
                            @elseif ((int) $s->open === 0)
                                <span class="chip bg-green-50 text-green-800">alle {{ $s->total }} bezahlt</span>
                            @else
                                <span class="chip">{{ $s->open }} von {{ $s->total }} offen</span>
                                <b class="tabular-nums">{{ \App\Support\Money::format((int) $s->open_cents) }}</b>
                            @endif
                        </span>
                    </a>
                @empty
                    <p class="py-2 text-zinc-600">Keine Fahrten.</p>
                @endforelse
            </div>
        </section>

        @include('treasury.partials.bank')
    </div>
</x-layouts.app>
