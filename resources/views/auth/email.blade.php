<x-layouts.app title="Anmelden">
    <div class="card mx-auto max-w-md">
        <x-fanclub-logo-hero />
        <h2 class="text-3xl">{{ $routePrefix === 'platform.' ? 'Plattformverwaltung' : 'Anmelden oder registrieren' }}</h2>
        <p class="mt-2 text-sm text-zinc-600">
            Gib deine E-Mail-Adresse ein. Wir schicken dir einen 6-stelligen Code, ein Passwort brauchst du nicht.
            @if ($routePrefix === 'fanclub.')
                Bist du neu hier, fragen wir danach nur noch deinen Namen ab.
            @endif
        </p>

        <form method="POST" action="{{ route($routePrefix.'login.send') }}" class="mt-5 grid gap-4">
            @csrf
            <label class="label">
                E-Mail-Adresse
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" class="input">
            </label>
            @error('email') <p class="error">{{ $message }}</p> @enderror
            <button type="submit" class="btn btn-primary">Code anfordern</button>
        </form>
    </div>
</x-layouts.app>
