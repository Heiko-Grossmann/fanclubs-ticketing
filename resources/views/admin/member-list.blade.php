<x-layouts.app title="Mitgliederliste">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-4xl">Mitgliederliste</h1>
            <p class="mt-1 text-sm text-zinc-600">
                {{ $total }} {{ $total === 1 ? 'Name' : 'Namen' }}. Mit dieser Liste werden Tickets für Mitglieder automatisch geprüft
                (Treffer / ähnlich / kein Treffer). Gespeichert werden nur Vor- und Nachname.
            </p>
        </div>
        <a href="{{ route('fanclub.admin.dashboard') }}" class="text-sm underline">Zurück zur Admin-Übersicht</a>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="text-2xl">Liste importieren</h2>
            <p class="mt-1 mb-4 text-sm text-zinc-600">
                CSV-Datei aus Excel („CSV (Trennzeichen-getrennt)“) mit den Spalten Vorname und Nachname, gern mit Kopfzeile.
                Weitere Spalten werden ignoriert. Alternativ Namen einfügen, je Zeile „Vorname;Nachname“ oder „Vorname Nachname“.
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
                    <textarea name="text" rows="5" class="input" placeholder="Vorname;Nachname">{{ old('text') }}</textarea>
                    <x-field-error name="text" />
                </label>
                <fieldset class="grid gap-2 text-sm">
                    <legend class="mb-1 text-zinc-600">Vorhandene Liste</legend>
                    <label class="flex items-center gap-2"><input type="radio" name="mode" value="append" class="size-4" @checked(old('mode', 'append') === 'append')> ergänzen (doppelte Namen werden übersprungen)</label>
                    <label class="flex items-center gap-2"><input type="radio" name="mode" value="replace" class="size-4" @checked(old('mode') === 'replace')> komplett ersetzen</label>
                    <x-field-error name="mode" />
                </fieldset>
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
                <div><button type="submit" class="btn btn-dark">Hinzufügen</button></div>
            </form>
        </section>
    </div>

    <section class="card mt-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl">Namen</h2>
            <form method="GET" class="flex gap-2" role="search">
                <input type="search" name="q" value="{{ $search }}" class="input min-h-9 py-1 text-sm" placeholder="Name suchen" aria-label="Name suchen">
                <button type="submit" class="btn btn-sm">Suchen</button>
            </form>
        </div>

        @if ($entries->isEmpty())
            <p class="mt-4 text-sm text-zinc-600">{{ $search !== '' ? 'Keine Namen gefunden.' : 'Noch keine Mitgliederliste. Ohne Liste prüfst du Bestellungen manuell.' }}</p>
        @else
            <div class="mt-4 divide-y divide-zinc-200 text-sm">
                @foreach ($entries as $entry)
                    <div class="flex items-center justify-between gap-3 py-2">
                        <span><b>{{ $entry->last_name }}</b>, {{ $entry->first_name }}</span>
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
