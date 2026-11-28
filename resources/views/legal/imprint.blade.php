@php $o = config('legal.operator'); @endphp
<x-layouts.app title="Impressum">
    <article class="prose-legal mx-auto max-w-3xl">
        <h1 class="text-4xl">Impressum</h1>

        <h2>Angaben gemäß § 5 DDG</h2>
        <p>
            {{ $o['name'] }}<br>
            {{ $o['street'] }}<br>
            {{ $o['city'] }}<br>
            {{ $o['country'] }}
        </p>

        <h2>Vertreten durch</h2>
        <p>Geschäftsführer: {{ $o['managing_director'] }}</p>

        <h2>Kontakt</h2>
        <p>
            Telefon: {{ $o['phone'] }}<br>
            E-Mail: <a href="mailto:{{ $o['email'] }}">{{ $o['email'] }}</a>
        </p>

        <h2>Registereintrag</h2>
        <p>Registergericht: {{ $o['register_court'] }}<br>Registernummer: {{ $o['register_number'] }}</p>

        <h2>Umsatzsteuer-ID</h2>
        <p>Umsatzsteuer-Identifikationsnummer gemäß § 27a UStG: {{ $o['vat_id'] }}</p>

        <h2>Hinweis zu den Fanclubs</h2>
        <p>
            {{ config('app.name') }} ist eine Plattform, über die Fanclubs Fahrten an ihre Mitglieder vergeben.
            Für die Inhalte und Angebote der einzelnen Fanclubs (Fahrten, Preise, Vergabe) ist der jeweilige Fanclub verantwortlich.
            Zahlungen gehen direkt an den Fanclub, nicht an den Betreiber der Plattform.
            {{ config('app.name') }} steht in keiner Verbindung zu Fußballvereinen oder deren Marken.
        </p>

        <h2>Verbraucherstreitbeilegung</h2>
        <p>Wir sind nicht bereit oder verpflichtet, an Streitbeilegungsverfahren vor einer Verbraucherschlichtungsstelle teilzunehmen.</p>

        <h2>Haftung für Inhalte und Links</h2>
        <p>
            Als Diensteanbieter sind wir für eigene Inhalte auf diesen Seiten nach den allgemeinen Gesetzen verantwortlich.
            Für fremde Inhalte, insbesondere Angaben der Fanclubs und verlinkte Seiten Dritter, übernehmen wir keine Gewähr.
            Bei Bekanntwerden von Rechtsverletzungen entfernen wir entsprechende Inhalte oder Links umgehend.
        </p>
    </article>
</x-layouts.app>
