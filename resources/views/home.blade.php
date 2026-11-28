<x-layouts.app>
    <section class="max-w-2xl">
        <h1 class="text-4xl">Auswärtsfahrten für Fanclubs</h1>
        <p class="mt-3 text-zinc-600">
            Tickets und Busplätze fair an Mitglieder vergeben: mit Vorabbuchung für den Vorstand, Mitgliederphase
            und Freigabe der Restplätze. Bezahlt wird direkt auf das Konto des Fanclubs.
        </p>
        <p class="mt-3 text-zinc-600">
            Mitglieder erreichen ihren Fanclub über die Adresse, die der Fanclub ihnen mitteilt
            (z. B. <span class="font-mono text-sm">{{ url('/dein-fanclub') }}</span>).
        </p>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('fanclub-request.create') }}" class="btn btn-primary">Zugang für deinen Fanclub anfragen</a>
            <a href="{{ route('platform.login') }}" class="btn">Plattformverwaltung</a>
        </div>
    </section>
</x-layouts.app>
