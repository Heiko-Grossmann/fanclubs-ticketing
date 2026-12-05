<x-layouts.app title="Admin">
    <h1 class="text-4xl">Admin · {{ $fanclub->name }}</h1>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <a href="{{ route('fanclub.admin.trips.index') }}" class="card block hover:border-zinc-400">
            <div class="text-sm text-zinc-600">Kommende Fahrten</div>
            <div class="mt-1 font-display text-5xl font-bold">{{ $upcomingTripCount }}</div>
        </a>
        <a href="{{ route('fanclub.admin.members.index') }}#offen" class="card block hover:border-zinc-400">
            <div class="text-sm text-zinc-600">Offene Registrierungen</div>
            <div class="mt-1 font-display text-5xl font-bold {{ $pendingCount > 0 ? 'text-accent-ink' : '' }}">{{ $pendingCount }}</div>
        </a>
        <a href="{{ route('fanclub.admin.members.index') }}" class="card block hover:border-zinc-400">
            <div class="text-sm text-zinc-600">Aktive Mitglieder</div>
            <div class="mt-1 font-display text-5xl font-bold">{{ $activeCount }}</div>
        </a>
        <div class="card">
            <div class="text-sm text-zinc-600">Admins</div>
            <div class="mt-1 font-display text-5xl font-bold">{{ $adminCount }}</div>
        </div>
    </div>

    @php
        $tariff = $fanclub->planType();
        $limit = $fanclub->member_limit;
        $used = \App\Support\MemberLimit::used($fanclub);
        $nearFull = $limit !== null && $used * 100 >= $limit * \App\Support\MemberLimit::WARN_PERCENT;
        $demoEnds = $tariff === \App\Enums\FanclubPlan::Demo ? $fanclub->contract_ends_at : null;
    @endphp
    @if ($tariff || $limit !== null)
        <section class="card mt-4 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
            <div>
                <div class="text-sm text-zinc-600">Tarif</div>
                <div class="font-display text-2xl font-bold">{{ $fanclub->tariffLabel() }}</div>
                @if ($demoEnds)
                    <div @class(['text-sm', 'font-semibold text-accent-ink' => $demoEnds->lte(today()->addDays(7)), 'text-zinc-600' => $demoEnds->gt(today()->addDays(7))])>
                        Demo {{ $demoEnds->lt(today()) ? 'abgelaufen am' : 'bis' }} {{ $demoEnds->isoFormat('DD.MM.YYYY') }}
                    </div>
                @endif
            </div>
            @if ($limit !== null)
                <div class="min-w-56 flex-1 sm:max-w-sm">
                    <div class="flex justify-between text-sm">
                        <span>Zugänge belegt</span>
                        <b @class(['text-accent-ink' => $nearFull])>{{ $used }} von {{ number_format($limit, 0, ',', '.') }}</b>
                    </div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-zinc-200" role="presentation">
                        <div class="h-full {{ $nearFull ? 'bg-accent' : 'bg-brand' }}" style="width: {{ min(100, $limit > 0 ? (int) round($used * 100 / $limit) : 100) }}%"></div>
                    </div>
                    <p class="mt-1 text-xs text-zinc-600">
                        Mitglieder, Nichtmitglieder und Admins, aktiv oder wartend; gesperrte zählen nicht.
                        @if ($used >= $limit)
                            <b class="text-accent-ink">Neue Registrierungen sind gesperrt.</b>
                        @endif
                        Mehr Zugänge beim Plattform-Betreiber.
                    </p>
                </div>
            @endif
        </section>
    @endif

    @if ($adminCount < 2)
        <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Empfehlung: Trage mindestens einen zweiten Admin ein, damit der Fanclub bei Abwesenheit handlungsfähig bleibt.
        </p>
    @endif

    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ route('fanclub.admin.trips.index') }}" class="btn btn-dark">Fahrten verwalten</a>
        <a href="{{ route('fanclub.admin.members.index') }}" class="btn btn-dark">Mitglieder verwalten</a>
        <a href="{{ route('fanclub.admin.member-list.index') }}" class="btn">Mitgliederliste (Abgleich)</a>
        @if ($isTreasurer)
            <a href="{{ route('fanclub.treasury.index') }}" class="btn">Kasse</a>
        @endif
        <a href="{{ route('fanclub.admin.settings.edit') }}" class="btn">Einstellungen</a>
        <a href="{{ route('fanclub.home') }}" class="btn">Zur Mitgliederansicht</a>
    </div>

    <details class="card mt-6" @if ($supportSessions->contains(fn ($s) => $s->isActive())) open @endif>
        <summary class="cursor-pointer font-display text-2xl font-bold">Support-Zugriffe ({{ $supportSessions->count() }})</summary>
        <p class="mt-2 text-sm text-zinc-600">
            Der Support von {{ config('app.name') }} öffnet den Admin-Bereich nur mit Anlass und zeitlich begrenzt.
            Aktionen in einer Support-Sitzung sind im Änderungsprotokoll als „Support“ gekennzeichnet.
        </p>
        <div class="mt-3 divide-y divide-zinc-200 text-sm">
            @forelse ($supportSessions as $s)
                <div class="grid gap-1 py-2 sm:grid-cols-[11rem_12rem_minmax(0,1fr)]">
                    <span class="text-zinc-600">{{ $s->started_at->isoFormat('DD.MM.YY HH:mm') }}–{{ $s->endsAt()->format('H:i') }}</span>
                    <span>{{ $s->user?->full_name ?? 'Support' }}</span>
                    <span>{{ $s->reason }} @if ($s->isActive()) <span class="chip bg-amber-50 text-amber-900">aktiv</span> @endif</span>
                </div>
            @empty
                <p class="py-2 text-zinc-600">Bisher keine Support-Zugriffe.</p>
            @endforelse
        </div>
    </details>
</x-layouts.app>
