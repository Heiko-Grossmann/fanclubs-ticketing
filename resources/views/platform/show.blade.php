@php use App\Enums\FanclubStatus; @endphp
<x-layouts.app :title="$club->name.' · Plattform'">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-4xl">{{ $club->name }}</h1>
            <p class="mt-1 text-sm text-zinc-600">
                <span class="font-mono">/{{ $club->slug }}</span>
                · <span @class(['chip', 'bg-green-50 text-green-800' => $club->isActive(), 'bg-red-50 text-red-800' => ! $club->isActive()])>{{ $club->status->label() }}</span>
                · seit {{ ($club->approved_at ?? $club->created_at)->isoFormat('DD.MM.YYYY') }}
                @if ($club->slugRedirects->isNotEmpty())
                    · frühere Adressen (weitergeleitet): {{ $club->slugRedirects->map(fn ($r) => '/'.$r->slug)->implode(', ') }}
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('platform.fanclubs.edit', ['fanclub' => $club]) }}" class="btn btn-dark">Bearbeiten</a>
            @if ($club->isActive())
                <a href="{{ route('fanclub.home', ['fanclub' => $club->slug]) }}" class="btn">Öffnen</a>
                <a href="{{ route('platform.support.index', ['fanclub' => $club->id]) }}" class="btn">Support-Sitzung</a>
            @endif
            <a href="{{ route('platform.index') }}" class="btn">Alle Fanclubs</a>
        </div>
    </div>

    @error('admins')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card">
            <div class="text-sm text-zinc-600">Tarif</div>
            <div class="mt-1 font-display text-3xl font-bold">{{ $club->planType()?->label() ?? '–' }}</div>
            @if ($club->member_limit !== null)
                @php $used = \App\Support\MemberLimit::used($club); @endphp
                <div @class(['text-xs', 'font-semibold text-accent-ink' => $used * 100 >= $club->member_limit * \App\Support\MemberLimit::WARN_PERCENT, 'text-zinc-600' => $used * 100 < $club->member_limit * \App\Support\MemberLimit::WARN_PERCENT])>
                    {{ $used }} von {{ number_format($club->member_limit, 0, ',', '.') }} Zugängen belegt
                </div>
            @endif
        </div>
        <div class="card">
            <div class="text-sm text-zinc-600">Vertragsende</div>
            <div @class(['mt-1 font-display text-3xl font-bold', 'text-accent-ink' => $club->contract_ends_at?->lt(today()->addDays(30))])>
                {{ $club->contract_ends_at?->isoFormat('DD.MM.YYYY') ?? 'offen' }}
            </div>
        </div>
        <div class="card">
            <div class="text-sm text-zinc-600">Aktive Mitglieder</div>
            <div class="mt-1 font-display text-3xl font-bold">{{ $usage['members'] }}</div>
            @if ($usage['pending']) <div class="text-xs text-zinc-600">{{ $usage['pending'] }} warten auf Freigabe</div> @endif
        </div>
        <div class="card">
            <div class="text-sm text-zinc-600">Fahrten (kommende)</div>
            <div class="mt-1 font-display text-3xl font-bold">{{ $usage['trips'] }} <span class="text-xl">({{ $usage['upcoming'] }})</span></div>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="text-2xl">Admins ({{ $admins->count() }})</h2>
            @if ($admins->count() < 2)
                <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">Empfehlung: mindestens zwei Admins.</p>
            @endif
            <div class="mt-3 divide-y divide-zinc-200 text-sm">
                @foreach ($admins as $membership)
                    @php $user = $membership->user; @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <div>
                            <b>{{ $user->full_name }}</b>
                            <span class="block break-all text-zinc-600">
                                {{ $user->email }}
                                · 2FA {{ $user->hasTwoFactorEnabled() ? 'eingerichtet' : 'noch nicht eingerichtet' }}
                                @if ($user->last_login_at) · zuletzt {{ $user->last_login_at->isoFormat('DD.MM.YYYY') }} @endif
                            </span>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            @if ($user->hasTwoFactorEnabled() && ! $user->is(auth()->user()))
                                <form method="POST" action="{{ route('platform.fanclubs.admins.reset-two-factor', ['fanclub' => $club, 'user' => $user]) }}"
                                      data-confirm="Zwei-Faktor-Anmeldung von {{ $user->full_name }} zurücksetzen? Nur tun, wenn die Person sicher identifiziert ist (z. B. telefonisch)." data-confirm-ok="2FA zurücksetzen" data-confirm-danger
                                      >
                                    @csrf
                                    <button type="submit" class="btn btn-sm">2FA zurücksetzen</button>
                                </form>
                            @endif
                            @if ($admins->count() > 1)
                                <form method="POST" action="{{ route('platform.fanclubs.admins.destroy', ['fanclub' => $club, 'user' => $user]) }}"
                                      data-confirm="{{ $user->full_name }} die Admin-Rechte entziehen? Die Person bleibt Mitglied." data-confirm-ok="Admin entfernen" data-confirm-danger
                                      >
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm">Admin entfernen</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('platform.fanclubs.admins.store', ['fanclub' => $club]) }}" class="mt-4 grid gap-3 border-t border-zinc-200 pt-4" novalidate>
                @csrf
                <b class="text-sm">Admin hinzufügen</b>
                <label class="label">
                    E-Mail-Adresse
                    <input type="email" name="email" class="input" required value="{{ old('email') }}">
                    <x-field-error name="email" />
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="label">Vorname (nur für neues Konto) <input type="text" name="first_name" class="input" maxlength="100" value="{{ old('first_name') }}"><x-field-error name="first_name" /></label>
                    <label class="label">Nachname (nur für neues Konto) <input type="text" name="last_name" class="input" maxlength="100" value="{{ old('last_name') }}"><x-field-error name="last_name" /></label>
                </div>
                <div><button type="submit" class="btn btn-dark">Als Admin eintragen</button></div>
            </form>
        </section>

        <section class="card">
            <h2 class="text-2xl">Nutzung je Spielmonat</h2>
            <p class="mt-1 text-sm text-zinc-600">Letzte 12 Monate und die nächsten 3. Tickets = belegte Plätze, davon bezahlt bzw. zugewiesen.</p>
            <table class="mt-3 w-full text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-left text-zinc-600">
                        <th class="py-1 font-normal">Monat</th>
                        <th class="py-1 text-right font-normal">Fahrten</th>
                        <th class="py-1 text-right font-normal">Bestellungen</th>
                        <th class="py-1 text-right font-normal">Tickets</th>
                        <th class="py-1 text-right font-normal">bezahlt</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    @foreach ($usage['months'] as $row)
                        <tr @class(['border-b border-zinc-100', 'text-zinc-400' => $row['trips'] === 0])>
                            <td class="py-1">{{ $row['label'] }}</td>
                            <td class="py-1 text-right">{{ $row['trips'] }}</td>
                            <td class="py-1 text-right">{{ $row['orders'] }}</td>
                            <td class="py-1 text-right">{{ $row['tickets'] }}</td>
                            <td class="py-1 text-right">{{ $row['paid'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>

    <details class="card mt-6">
        <summary class="cursor-pointer font-display text-2xl font-bold">Protokoll der Plattform-Aktionen ({{ $log->count() }})</summary>
        <div class="mt-3 divide-y divide-zinc-200 text-sm">
            @forelse ($log as $entry)
                <div class="grid gap-1 py-2 sm:grid-cols-[9rem_12rem_minmax(0,1fr)]">
                    <span class="text-zinc-600">{{ $entry->created_at->isoFormat('DD.MM.YY HH:mm') }}</span>
                    <span>{{ $entry->user?->full_name ?? 'System' }}</span>
                    <span>
                        <b>{{ \App\Support\AuditLabels::label($entry->action) }}</b>@if ($detail = \App\Support\AuditLabels::detail($entry)): {{ $detail }}@endif
                    </span>
                </div>
            @empty
                <p class="text-zinc-600">Noch keine Einträge.</p>
            @endforelse
        </div>
    </details>

    <section class="card mt-6 border-red-200" aria-labelledby="delete-title">
        <h2 id="delete-title" class="text-2xl">Fanclub löschen</h2>
        @if ($club->status === FanclubStatus::Suspended)
            <p class="mt-2 text-sm text-zinc-700">
                Löscht <b>{{ $club->name }}</b> mit allen Daten endgültig: Fahrten, Bestellungen, Zahlungsaufforderungen,
                Mitgliedschaften, Mitgliederliste, Support-Sitzungen und Änderungsprotokoll. Konten, die danach in keinem
                Fanclub mehr sind, werden ebenfalls gelöscht. Das lässt sich nicht rückgängig machen; Deploy-Dumps und
                Server-Sicherungen enthalten die Daten noch bis zu etwa 5 Wochen.
            </p>
            <form method="POST" action="{{ route('platform.fanclubs.purge', ['fanclub' => $club]) }}" class="mt-4 grid max-w-md gap-3">
                @csrf @method('DELETE')
                <label class="label">
                    Zur Bestätigung den Namen des Fanclubs eintippen: <b class="text-zinc-900">{{ $club->name }}</b>
                    <input type="text" name="confirm_name" required autocomplete="off" class="input">
                </label>
                <x-field-error name="confirm_name" />
                <button type="submit" class="btn btn-danger w-fit">Fanclub endgültig löschen</button>
            </form>
        @else
            <p class="mt-2 text-sm text-zinc-700">
                Löschen ist nur bei gesperrten Fanclubs möglich. Sperre den Fanclub zuerst; seine Mitglieder und Admins
                kommen dann nicht mehr hinein, die Daten bleiben bis zum Löschen erhalten.
            </p>
        @endif
    </section>
</x-layouts.app>
