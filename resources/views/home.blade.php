@php
    // Feature cards: title, text, SVG path (24x24, stroke icons)
    $features = [
        [
            'title' => 'Mitglieder verwalten',
            'text' => 'Mitglieder registrieren sich selbst, du gibst sie frei. Die Mitgliederliste importierst du einmal als Excel-Datei (CSV), danach gleicht die Plattform Namen automatisch ab. Vorstand und VIPs bekommen auf Wunsch ein Vorabrecht.',
            'icon' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
        ],
        [
            'title' => 'Fahrten planen',
            'text' => 'Spiel, Anstoß, Treffpunkt, Ticketkategorien mit Kontingent und Preis, Busplätze: alles an einer Stelle. Buchungsstarts legst du fest oder lässt sie automatisch „X Tage vor dem Spiel“ berechnen.',
            'icon' => 'M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12',
        ],
        [
            'title' => 'Tickets fair vergeben',
            'text' => 'Erst Vorstand und VIPs, dann alle Mitglieder, dann die Restplätze für Gäste. Countdown bis zum Start, kein Überbuchen, auf Wunsch mit Warteliste oder ganz ohne Kontingent mit Vergabe durch euch.',
            'icon' => 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z',
        ],
        [
            'title' => 'Zahlungen im Blick',
            'text' => 'Zahlungsaufforderung mit Betrag, Frist und GiroCode per Mail. Das Geld geht direkt auf das Konto eures Fanclubs, nie über uns. Zahlungseingänge hakst du in der Übersicht ab.',
            'icon' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z',
        ],
        [
            'title' => 'Listen auf Knopfdruck',
            'text' => 'Bestellübersicht mit Filtern und Massenaktionen, Export der Ticketdaten für den Verein und Busliste für die Abfahrt. Jede Änderung steht im Protokoll.',
            'icon' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z',
        ],
        [
            'title' => 'Datenschutz eingebaut',
            'text' => 'Server in Deutschland, Anmeldung per E-Mail-Code ohne Passwort, keine Tracker. Ticketdaten werden einige Monate nach dem Spiel automatisch anonymisiert. Die Daten gehören eurem Fanclub.',
            'icon' => 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z',
        ],
    ];

    $steps = [
        ['Zugang beantragen', 'Name des Fanclubs, Wunschadresse und Kontaktperson angeben.'],
        ['Freischaltung', 'Wir prüfen die Anfrage und schalten euch frei. Die Kontaktperson wird erster Admin.'],
        ['Einrichten', 'Bankverbindung, Farben und Mitgliederliste hinterlegen, erste Fahrt anlegen.'],
        ['Losfahren', 'Mitglieder buchen über eure eigene Adresse, ihr behaltet alles im Blick.'],
    ];
@endphp
<x-layouts.app>
    {{-- Hero --}}
    <section class="overflow-hidden rounded-3xl bg-brand text-white">
        <div class="grid items-center gap-8 px-6 py-10 sm:px-10 sm:py-14 md:grid-cols-[1.3fr_1fr]">
            {{-- min-w-0: let long buttons wrap instead of widening the column on phones --}}
            <div class="min-w-0">
                <p class="text-sm font-semibold tracking-wide uppercase opacity-80">Für Fanclubs, die gemeinsam reisen</p>
                <h1 class="mt-2 text-4xl sm:text-5xl">Auswärtsfahrten planen, ohne Zettelwirtschaft</h1>
                <p class="mt-4 max-w-xl text-lg leading-relaxed opacity-90">
                    Mitglieder verwalten, Tickets und Busplätze fair vergeben, Zahlungen im Blick behalten:
                    {{ config('app.name') }} nimmt eurem Fanclub die Organisation rund um jede Fahrt ab.
                </p>
                <div class="mt-7 flex flex-wrap gap-3">
                    <a href="{{ route('fanclub-request.create') }}" class="btn border-white bg-white text-center text-base whitespace-normal text-brand hover:bg-chalk">Zugang für meinen Fanclub beantragen</a>
                    <a href="#so-gehts" class="btn border-white/40 bg-transparent text-white hover:border-white">So funktioniert’s</a>
                </div>
            </div>

            {{-- Illustration: simplified trip card --}}
            <div class="hidden md:block" aria-hidden="true">
                <div class="rotate-2 rounded-2xl bg-white p-5 text-zinc-900 shadow-2xl">
                    <div class="flex items-center justify-between">
                        <span class="chip">Auswärtsfahrt</span>
                        <span class="text-xs text-zinc-500">Sa · 15:30 Uhr</span>
                    </div>
                    <p class="mt-3 font-display text-2xl font-bold">Auswärtsspiel</p>
                    <p class="text-sm text-zinc-500">Abfahrt 07:00 Uhr · Treffpunkt Vereinsheim</p>
                    <div class="mt-4 grid gap-2 text-sm">
                        @foreach ([['Stehplatz', 82], ['Sitzplatz', 55], ['Bus', 70]] as [$label, $percent])
                            <div>
                                <div class="flex justify-between"><span>{{ $label }}</span><span class="text-zinc-500">{{ $percent }} %</span></div>
                                <div class="mt-1 h-2 rounded-full bg-chalk"><div class="h-2 rounded-full bg-accent" style="width: {{ $percent }}%"></div></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-5 rounded-lg bg-chalk px-3 py-2 text-center text-sm font-semibold">Buchung startet in 02:14:37</div>
                </div>
            </div>
        </div>
    </section>

    {{-- Features --}}
    <section class="mt-14" aria-labelledby="features-title">
        <h2 id="features-title" class="text-3xl sm:text-4xl">Alles für eure Fahrten an einem Ort</h2>
        <p class="mt-2 max-w-2xl text-zinc-600">
            Vom Anlegen der Fahrt bis zur Busliste am Spieltag: Der Vorstand spart sich Tabellen, Mail-Verteiler und Nachfragen,
            die Mitglieder buchen bequem am Handy.
        </p>
        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($features as $feature)
                <div class="card">
                    <span class="inline-flex size-11 items-center justify-center rounded-xl bg-chalk text-accent-ink">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" class="size-6" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $feature['icon'] }}" />
                        </svg>
                    </span>
                    <h3 class="mt-4 text-xl">{{ $feature['title'] }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-zinc-600">{{ $feature['text'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Steps --}}
    <section id="so-gehts" class="mt-14 scroll-mt-6 rounded-3xl bg-chalk px-6 py-10 sm:px-10" aria-labelledby="steps-title">
        <h2 id="steps-title" class="text-3xl sm:text-4xl">So kommt euer Fanclub an Bord</h2>
        <ol class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($steps as $i => [$title, $text])
                <li>
                    <span class="inline-flex size-10 items-center justify-center rounded-full bg-brand font-display text-xl font-bold text-white">{{ $i + 1 }}</span>
                    <h3 class="mt-3 text-xl">{{ $title }}</h3>
                    <p class="mt-1 text-sm leading-relaxed text-zinc-600">{{ $text }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Members --}}
    <section class="mt-14 grid gap-4 md:grid-cols-2">
        <div class="card">
            <h2 class="text-2xl">Du bist Mitglied?</h2>
            <p class="mt-2 text-sm leading-relaxed text-zinc-600">
                Dein Fanclub hat eine eigene Adresse, zum Beispiel
                <span class="font-mono text-zinc-900">{{ url('/dein-fanclub') }}</span>.
                Den Link bekommst du vom Vorstand. Dort meldest du dich mit deiner E-Mail-Adresse an, ganz ohne Passwort.
            </p>
        </div>
        <div class="card">
            <h2 class="text-2xl">Euer Geld bleibt bei euch</h2>
            <p class="mt-2 text-sm leading-relaxed text-zinc-600">
                Mitglieder überweisen direkt auf das Konto eures Fanclubs. {{ config('app.name') }} wickelt keine Zahlungen ab
                und hat keinen Zugriff auf euer Konto.
            </p>
        </div>
    </section>

    {{-- Call to action --}}
    <section class="mt-14 rounded-3xl border border-zinc-200 px-6 py-10 text-center sm:px-10">
        <h2 class="text-3xl sm:text-4xl">Bereit für die nächste Fahrt?</h2>
        <p class="mx-auto mt-2 max-w-xl text-zinc-600">
            Stell eine Anfrage für euren Fanclub. Wir melden uns, sobald ihr freigeschaltet seid.
        </p>
        <a href="{{ route('fanclub-request.create') }}" class="btn btn-primary mt-6 text-center text-base whitespace-normal">Zugang für meinen Fanclub beantragen</a>
    </section>

    <p class="mt-10 text-center text-xs text-zinc-500">
        <a href="{{ route('platform.login') }}" class="underline">Plattformverwaltung</a>
    </p>
</x-layouts.app>
