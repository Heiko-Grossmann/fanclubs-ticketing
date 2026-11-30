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
        <a href="{{ route('fanclub.admin.settings.edit') }}" class="btn">Einstellungen</a>
        <a href="{{ route('fanclub.home') }}" class="btn">Zur Mitgliederansicht</a>
    </div>
</x-layouts.app>
