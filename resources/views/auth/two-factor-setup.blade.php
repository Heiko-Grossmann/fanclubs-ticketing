<x-layouts.app title="Zwei-Faktor-Anmeldung einrichten">
    <div class="card mx-auto max-w-lg">
        <h2 class="text-3xl">Zwei-Faktor-Anmeldung einrichten</h2>
        <p class="mt-2 text-sm text-zinc-600">
            Admin-Bereiche und die Kasse sind zusätzlich mit einem Code aus einer Authenticator-App geschützt
            (z. B. 2FAS, Aegis, Google oder Microsoft Authenticator).
        </p>

        <ol class="mt-4 grid list-decimal gap-3 pl-5 text-sm">
            <li>App öffnen und den QR-Code scannen.</li>
            <li>Den 6-stelligen Code aus der App unten eingeben.</li>
        </ol>

        <div class="mt-4 flex flex-wrap items-center gap-5">
            <div class="rounded-lg border border-zinc-200 bg-white p-2" aria-label="QR-Code für die Authenticator-App">
                {!! $qrSvg !!}
            </div>
            <div class="text-sm">
                <p class="text-zinc-600">Scannen nicht möglich? Schlüssel von Hand eingeben:</p>
                <p class="mt-1 font-mono text-base break-all select-all">{{ $secret }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-5 grid gap-4">
            @csrf
            <label class="label">
                Code aus der App
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required
                       class="input text-center font-mono text-2xl tracking-[0.4em]">
            </label>
            @error('code') <p class="error">{{ $message }}</p> @enderror
            <button type="submit" class="btn btn-primary">Bestätigen</button>
        </form>
    </div>
</x-layouts.app>
