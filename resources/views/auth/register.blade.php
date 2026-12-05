<x-layouts.app title="Registrieren">
    <div class="card mx-auto max-w-md">
        <x-fanclub-logo-hero />
        <h2 class="text-3xl">Fast geschafft</h2>
        <p class="mt-2 text-sm text-zinc-600">
            Deine E-Mail-Adresse <b class="text-zinc-900">{{ $email }}</b> ist bestätigt. Wie heißt du?
            Ein Admin von {{ $fanclub->name }} prüft danach deine Registrierung und schaltet dich frei.
        </p>

        <form method="POST" action="{{ route('fanclub.register.store') }}" class="mt-5 grid gap-4">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="label">
                    Vorname
                    <input type="text" name="first_name" value="{{ old('first_name') }}" required maxlength="100" autocomplete="given-name" class="input">
                </label>
                <label class="label">
                    Nachname
                    <input type="text" name="last_name" value="{{ old('last_name') }}" required maxlength="100" autocomplete="family-name" class="input">
                </label>
            </div>
            @error('first_name') <p class="error">{{ $message }}</p> @enderror
            @error('last_name') <p class="error">{{ $message }}</p> @enderror

            <p class="text-xs text-zinc-500">
                Wir speichern nur Name und E-Mail-Adresse, damit der Fanclub dich als Mitglied zuordnen und dir Tickets
                vergeben kann. Wird deine Registrierung abgelehnt, löschen wir die Daten nach 30 Tagen.
            </p>

            <button type="submit" class="btn btn-primary">Registrierung absenden</button>
        </form>
    </div>
</x-layouts.app>
