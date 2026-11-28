<x-layouts.app title="Mitgliederliste">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-4xl">Mitgliederliste</h1>
            <p class="mt-1 max-w-3xl text-sm text-zinc-600">
                {{ $total }} {{ $total === 1 ? 'Person' : 'Personen' }}, davon {{ $withEmail }} mit E-Mail-Adresse.
                Wer sich mit einer Adresse von dieser Liste anmeldet, ist ohne Freigabe als Mitglied freigeschaltet.
                Mit den Namen werden außerdem die Tickets für Mitglieder geprüft (Treffer / ähnlich / kein Treffer).
            </p>
        </div>
        <a href="{{ route('fanclub.admin.dashboard') }}" class="text-sm underline">Zurück zur Admin-Übersicht</a>
    </div>

    @if ($notWelcomed > 0)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span>{{ $notWelcomed }} {{ $notWelcomed === 1 ? 'Adresse hat' : 'Adressen haben' }} noch keine Begrüßungsmail bekommen und {{ $notWelcomed === 1 ? 'nutzt' : 'nutzen' }} die Plattform noch nicht.</span>
            <form method="POST" action="{{ route('fanclub.admin.member-list.welcome') }}"
                  data-confirm="Begrüßungsmail an {{ $notWelcomed }} {{ $notWelcomed === 1 ? 'Adresse' : 'Adressen' }} senden?" onsubmit="return confirm(this.dataset.confirm)">
                @csrf
                <button type="submit" class="btn btn-sm">Begrüßungsmail senden</button>
            </form>
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="text-2xl">Liste importieren</h2>
            <p class="mt-1 mb-4 text-sm text-zinc-600">
                CSV-Datei aus Excel („CSV (Trennzeichen-getrennt)“) mit den Spalten Vorname, Nachname und optional E-Mail, gern mit Kopfzeile.
                Weitere Spalten werden ignoriert. Alternativ einfügen, je Zeile „Vorname;Nachname;E-Mail“.
            </p>
            <form method="POST" action="{{ route('fanclub.admin.member-list.import') }}" enctype="multipart/form-data" class="grid gap-4" novalidate>
                @csrf
                <label class="label">
                    CSV-Datei
                    <input type="file" name="file" accept=".csv,.txt,text/csv,text/plain" class="input">
                    <x-field-error name="file" />
                </label>
                <label class="label">
                    oder Namen einfügen
                    <textarea name="text" rows="5" class="input" placeholder="Vorname;Nachname;E-Mail">{{ old('text') }}</textarea>
                    <x-field-error name="text" />
                </label>
                <fieldset class="grid gap-2 text-sm">
                    <legend class="mb-1 text-zinc-600">Vorhandene Liste</legend>
                    <label class="flex items-center gap-2"><input type="radio" name="mode" value="append" class="size-4" @checked(old('mode', 'append') === 'append')> ergänzen (doppelte Namen werden übersprungen, fehlende E-Mail-Adressen ergänzt)</label>
                    <label class="flex items-center gap-2"><input type="radio" name="mode" value="replace" class="size-4" @checked(old('mode') === 'replace')> komplett ersetzen</label>
                    <x-field-error name="mode" />
                </fieldset>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="welcome" value="1" class="mt-0.5 size-4" @checked(old('welcome'))>
                    <span>Begrüßungsmail an neue Adressen senden (Hinweis auf die Plattform, einmalig je Adresse)</span>
                </label>
                <p class="text-xs text-zinc-600">Wer von der Liste entfernt wird, behält sein Konto. Ob jemand Mitglied ist, änderst du unter <a href="{{ route('fanclub.admin.members.index') }}" class="underline">Mitglieder</a>.</p>
                <div><button type="submit" class="btn btn-primary">Importieren</button></div>
            </form>
        </section>

        <section class="card">
            <h2 class="text-2xl">Einzeln hinzufügen</h2>
            <form method="POST" action="{{ route('fanclub.admin.member-list.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
                @csrf
                <label class="label">
                    Vorname
                    <input type="text" name="first_name" class="input" maxlength="100" required value="{{ old('first_name') }}">
                    <x-field-error name="first_name" />
                </label>
                <label class="label">
                    Nachname
                    <input type="text" name="last_name" class="input" maxlength="100" required value="{{ old('last_name') }}">
                    <x-field-error name="last_name" />
                </label>
                <label class="label sm:col-span-2">
                    <span>E-Mail-Adresse <span class="text-zinc-500">(optional)</span></span>
                    <input type="email" name="email" class="input" maxlength="255" value="{{ old('email') }}">
                    <x-field-error name="email" />
                </label>
                <label class="flex items-start gap-2 text-sm sm:col-span-2">
                    <input type="checkbox" name="welcome" value="1" class="mt-0.5 size-4" @checked(old('welcome'))>
                    <span>Begrüßungsmail senden</span>
                </label>
                <div><button type="submit" class="btn btn-dark">Hinzufügen</button></div>
            </form>
        </section>
    </div>

    <section class="card mt-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl">Personen</h2>
            <form method="GET" class="flex gap-2" role="search">
                <input type="search" name="q" value="{{ $search }}" class="input min-h-9 py-1 text-sm" placeholder="Name oder E-Mail" aria-label="Name oder E-Mail suchen">
                <button type="submit" class="btn btn-sm">Suchen</button>
            </form>
        </div>

        @if ($entries->isEmpty())
            <p class="mt-4 text-sm text-zinc-600">{{ $search !== '' ? 'Keine Personen gefunden.' : 'Noch keine Mitgliederliste. Ohne Liste gibst du Registrierungen und Bestellungen manuell frei.' }}</p>
        @else
            <div class="mt-4 divide-y divide-zinc-200 text-sm">
                @foreach ($entries as $entry)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <b>{{ $entry->last_name }}</b>, {{ $entry->first_name }}
                            @if ($entry->email)
                                <span class="block break-all text-zinc-600">
                                    {{ $entry->email }}
                                    @if ($entry->welcomed_at) · begrüßt {{ $entry->welcomed_at->format('d.m.Y') }} @endif
                                </span>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('fanclub.admin.member-list.destroy', ['entry' => $entry]) }}"
                              data-confirm="{{ $entry->fullName() }} von der Liste entfernen?" onsubmit="return confirm(this.dataset.confirm)">
                            @csrf @method('DELETE')
                            <button type="submit" class="cursor-pointer text-sm text-red-700 underline">Entfernen</button>
                        </form>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">{{ $entries->links() }}</div>
        @endif
    </section>
</x-layouts.app>
