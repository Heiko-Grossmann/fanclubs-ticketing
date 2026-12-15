<x-layouts.app title="Code eingeben">
    <div class="card mx-auto max-w-md">
        <x-fanclub-logo-hero />
        <h2 class="text-3xl">Code eingeben</h2>
        @if (session('code_not_sent'))
            <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
                <p>
                    <b>Der Code konnte gerade nicht verschickt werden.</b> Das liegt nicht an dir, der Mailversand ist gestört.
                    Bitte fordere in ein paar Minuten einen neuen Code an.
                </p>
                <p class="mt-2">
                    Kommt der Code an <b>{{ $email }}</b> doch noch an, kannst du ihn hier eingeben.
                    Er ist {{ \App\Services\LoginCodeService::TTL_MINUTES }} Minuten gültig.
                </p>
            </div>
        @else
            <p class="mt-2 text-sm text-zinc-600">
                Falls ein Zugang möglich ist, haben wir einen Code an <b class="text-zinc-900">{{ $email }}</b> geschickt.
                Er ist {{ \App\Services\LoginCodeService::TTL_MINUTES }} Minuten gültig. Schau auch im Spam-Ordner nach.
            </p>
        @endif

        <form method="POST" action="{{ route($routePrefix.'login.verify') }}" class="mt-5 grid gap-4">
            @csrf
            <label class="label">
                6-stelliger Code
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7"
                       required autofocus class="input text-center font-mono text-2xl tracking-[0.4em]">
            </label>
            @error('code') <p class="error">{{ $message }}</p> @enderror

            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" name="remember" value="1" class="mt-0.5 size-5 shrink-0" checked>
                <span>Gerät 30 Tage merken. Nur auf deinem eigenen Gerät verwenden.</span>
            </label>

            <button type="submit" class="btn btn-primary">Anmelden</button>
        </form>

        <p class="mt-4 text-sm">
            <a href="{{ route($routePrefix.'login') }}" class="underline">Andere E-Mail-Adresse oder neuen Code anfordern</a>
        </p>
    </div>
</x-layouts.app>
