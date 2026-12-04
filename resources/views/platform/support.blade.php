<x-layouts.app title="Support">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl">Support</h1>
        @if ($isAdmin)
            <a href="{{ route('platform.index') }}" class="btn">Alle Fanclubs</a>
        @endif
    </div>

    @if ($active)
        <div class="card mt-6 border-amber-300 bg-amber-50">
            <h2 class="text-2xl">Aktive Support-Sitzung: {{ $active->fanclub->name }}</h2>
            <p class="mt-1 text-sm text-amber-900">
                Anlass: {{ $active->reason }} · endet um {{ $active->expires_at->format('H:i') }} Uhr
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ route('fanclub.admin.dashboard', ['fanclub' => $active->fanclub->slug]) }}" class="btn btn-dark">Zum Admin-Bereich</a>
                <form method="POST" action="{{ route('platform.support.end') }}">
                    @csrf
                    <button type="submit" class="btn">Sitzung beenden</button>
                </form>
            </div>
        </div>
    @endif

    <div class="card mt-6 max-w-xl">
        <h2 class="text-2xl">Support-Sitzung starten</h2>
        <p class="mt-2 text-sm text-zinc-600">
            Öffnet den Admin-Bereich des Fanclubs für {{ $minutes }} Minuten. Der Fanclub sieht die Sitzung mit Anlass und deinem Namen;
            jede Aktion wird im Protokoll als Support gekennzeichnet. Eine laufende Sitzung wird dabei beendet.
        </p>
        <form method="POST" action="{{ route('platform.support.start') }}" class="mt-4 grid gap-4">
            @csrf
            <label class="label">
                Fanclub
                <select name="fanclub_id" required class="input">
                    <option value="">Bitte wählen</option>
                    @foreach ($fanclubs as $club)
                        <option value="{{ $club->id }}" @selected((string) old('fanclub_id', request('fanclub')) === (string) $club->id)>{{ $club->name }} (/{{ $club->slug }})</option>
                    @endforeach
                </select>
            </label>
            @error('fanclub_id') <p class="error">{{ $message }}</p> @enderror

            <label class="label">
                Anlass
                <input type="text" name="reason" value="{{ old('reason') }}" required minlength="5" maxlength="255" class="input"
                       placeholder="z. B. Anfrage des Vorstands per Mail vom 01.12. zur Zahlungsaufforderung">
            </label>
            <p class="text-xs text-zinc-500">Kurz und sachlich, möglichst ohne Namen von Mitgliedern.</p>
            @error('reason') <p class="error">{{ $message }}</p> @enderror

            <div><button type="submit" class="btn btn-primary">Sitzung starten</button></div>
        </form>
    </div>

    @if ($isAdmin)
        <div class="card mt-6">
            <h2 class="text-2xl">Support-Team</h2>
            <p class="mt-2 text-sm text-zinc-600">
                Support-Benutzer sehen nur diesen Bereich und kommen über Support-Sitzungen in die Fanclubs; Zwei-Faktor-Anmeldung ist Pflicht.
                Plattform-Admins werden nur per Konsole ernannt.
            </p>
            <div class="mt-3 divide-y divide-zinc-200 text-sm">
                @foreach ($team as $member)
                    <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>
                            <b>{{ $member->full_name }}</b> · {{ $member->email }}
                            <span class="chip {{ $member->is_platform_admin ? 'bg-zinc-100 text-zinc-800' : 'bg-blue-50 text-blue-900' }}">{{ $member->is_platform_admin ? 'Plattform-Admin' : 'Support' }}</span>
                            @if (! $member->hasTwoFactorEnabled()) <span class="text-zinc-500">· 2FA noch nicht eingerichtet</span> @endif
                        </span>
                        <div class="flex flex-wrap gap-1">
                            @if ($member->hasTwoFactorEnabled() && ! $member->is(auth()->user()))
                                <form method="POST" action="{{ route('platform.support.team.reset-two-factor', ['user' => $member]) }}"
                                      data-confirm="Zwei-Faktor-Anmeldung von {{ $member->full_name }} zurücksetzen? Nur tun, wenn die Person sicher identifiziert ist (z. B. telefonisch)." data-confirm-ok="2FA zurücksetzen" data-confirm-danger
                                      >
                                    @csrf
                                    <button type="submit" class="btn btn-sm">2FA zurücksetzen</button>
                                </form>
                            @endif
                            @if (! $member->is_platform_admin)
                                <form method="POST" action="{{ route('platform.support.team.destroy', ['user' => $member]) }}"
                                      data-confirm="{{ $member->full_name }} aus dem Support-Team entfernen? Offene Sitzungen werden beendet." data-confirm-ok="Entfernen" data-confirm-danger
                                      >
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm">Entfernen</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('platform.support.team.store') }}" class="mt-4 grid gap-4 rounded-xl border border-zinc-200 p-4">
                @csrf
                <div class="text-sm font-semibold">Support-Benutzer hinzufügen</div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <label class="label">Vorname <input type="text" name="first_name" value="{{ old('first_name') }}" required maxlength="100" class="input"></label>
                    <label class="label">Nachname <input type="text" name="last_name" value="{{ old('last_name') }}" required maxlength="100" class="input"></label>
                    <label class="label">E-Mail-Adresse <input type="email" name="email" value="{{ old('email') }}" required class="input"></label>
                </div>
                @error('first_name') <p class="error">{{ $message }}</p> @enderror
                @error('last_name') <p class="error">{{ $message }}</p> @enderror
                @error('email') <p class="error">{{ $message }}</p> @enderror
                <div><button type="submit" class="btn btn-dark">Hinzufügen</button></div>
            </form>
        </div>
    @endif

    <div class="card mt-6">
        <h2 class="text-2xl">{{ $isAdmin ? 'Letzte Support-Sitzungen' : 'Deine letzten Support-Sitzungen' }}</h2>
        <div class="mt-3 divide-y divide-zinc-200 text-sm">
            @forelse ($sessions as $s)
                <div class="grid gap-1 py-2 sm:grid-cols-[11rem_12rem_10rem_minmax(0,1fr)]">
                    <span class="text-zinc-600">{{ $s->started_at->isoFormat('DD.MM.YY HH:mm') }}–{{ $s->endsAt()->format('H:i') }}</span>
                    <span>{{ $s->user?->full_name ?? 'gelöschtes Konto' }}</span>
                    <span>{{ $s->fanclub->name }}</span>
                    <span>{{ $s->reason }} @if ($s->isActive()) <span class="chip bg-amber-50 text-amber-900">aktiv</span> @endif</span>
                </div>
            @empty
                <p class="py-2 text-zinc-600">Noch keine Support-Sitzungen.</p>
            @endforelse
        </div>
    </div>
</x-layouts.app>
