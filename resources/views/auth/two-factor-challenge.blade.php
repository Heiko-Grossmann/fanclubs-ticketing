<x-layouts.app title="Zwei-Faktor-Code">
    <div class="card mx-auto max-w-md">
        <h2 class="text-3xl">Code aus der Authenticator-App</h2>
        <p class="mt-2 text-sm text-zinc-600">Für den Admin-Bereich und die Kasse brauchen wir einmal pro Sitzung den aktuellen Code aus deiner App.</p>

        <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-5 grid gap-4">
            @csrf
            <label class="label">
                6-stelliger Code
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus
                       class="input text-center font-mono text-2xl tracking-[0.4em]">
            </label>
            @error('code') <p class="error">{{ $message }}</p> @enderror
            <button type="submit" class="btn btn-primary">Weiter</button>
        </form>

        <p class="mt-4 text-xs text-zinc-500">App verloren? Der Plattform-Betreiber kann die Zwei-Faktor-Anmeldung zurücksetzen.</p>
    </div>
</x-layouts.app>
