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
