@php
    $sections = \App\Http\Controllers\HelpController::SECTIONS;
    $chip = 'rounded bg-zinc-100 px-1.5 py-0.5 text-[13px] font-semibold text-zinc-800';
@endphp
<x-layouts.app title="Hilfe">
    <h1 class="text-4xl">Hilfe</h1>
    <p class="mt-2 max-w-3xl text-sm text-zinc-600">
        Kurze Anleitungen für alle, die {{ $fanclub?->name ?? config('app.name') }} nutzen. Die Abschnitte zu deinen Rollen sind aufgeklappt.
        Fragen zu Fahrten, Tickets und Zahlungen beantwortet der Vorstand deines Fanclubs.
        @auth
            @if (\App\Http\Controllers\SupportRequestController::enabled())
                Technische Probleme mit der Plattform? Dann schreib uns über <a href="{{ $fanclub ? route('fanclub.support-request.create') : route('support-request.create') }}" class="underline">Support</a>.
            @endif
        @endauth
    </p>

    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="Abschnitte">
        @foreach ($sections as $id => $title)
            <a href="#{{ $id }}" class="rounded-md border border-zinc-200 px-3 py-1 hover:bg-zinc-50">{{ $title }}</a>
        @endforeach
    </nav>

    <div class="help mt-6 grid gap-4 text-[15px] leading-relaxed">
        {{-- Login --}}
        <details id="login"{{ in_array('login', $open, true) ? ' open' : '' }} class="card group">
            <summary class="cursor-pointer text-2xl font-display font-bold">{{ $sections['login'] }}</summary>
            <div class="mt-3 grid gap-3">
                <p>Ein Passwort gibt es nicht. Du meldest dich mit deiner E-Mail-Adresse und einem Code an:</p>
                <ol class="ml-5 list-decimal space-y-1">
                    <li>Auf der Seite deines Fanclubs „Anmelden oder registrieren“ wählen und die E-Mail-Adresse eingeben, dann „Code anfordern“.</li>
                    <li>Den 6-stelligen Code aus der E-Mail eingeben. Er ist 10 Minuten gültig. Kommt keine Mail, schau im Spam-Ordner nach oder fordere über „Andere E-Mail-Adresse oder neuen Code anfordern“ einen neuen an.</li>
                    <li>„Gerät 30 Tage merken“ ist vorausgewählt: Dann bleibst du auf diesem Gerät 30 Tage angemeldet. Nur auf deinem eigenen Gerät verwenden.</li>
                </ol>
                <p><b>Zum ersten Mal hier?</b> Steht deine Adresse auf der Mitgliederliste des Fanclubs, bist du nach der Anmeldung sofort freigeschaltet. Sonst gibst du Vor- und Nachnamen an („Registrierung absenden“); ein Admin des Fanclubs prüft die Registrierung, und du bekommst eine E-Mail, sobald du freigeschaltet bist. Meldet die Seite, dass der Fanclub keine freien Zugänge hat, wende dich an den Vorstand deines Fanclubs.</p>
                <p><b>Tipp für den Buchungsstart:</b> Melde dich schon vorher an. Mit „Gerät merken“ musst du im entscheidenden Moment keinen Code abwarten.</p>
                <p><b>Wer bin ich gerade?</b> Oben rechts unter „Menü“ siehst du, mit welcher E-Mail-Adresse und in welcher Rolle du angemeldet bist. „Über mich“ zeigt alle deine Fanclubs, deine angemeldeten Geräte und „Auf allen anderen Geräten abmelden“ (z. B. nach dem Anmelden an einem fremden Rechner).</p>
                <p>Für Admins und Kassenwarte gibt es zusätzlich einen Code aus einer Authenticator-App (Zwei-Faktor-Anmeldung), einmal je Sitzung. Bei Verlust der App setzt der Plattform-Betreiber sie zurück.</p>
            </div>
        </details>

        {{-- Members --}}
        <details id="member"{{ in_array('member', $open, true) ? ' open' : '' }} class="card">
            <summary class="cursor-pointer text-2xl font-display font-bold">{{ $sections['member'] }}</summary>
            <div class="mt-3 grid gap-3">
                <h3 class="text-lg font-semibold">Fahrten und Buchungsphasen</h3>
                <p>Auf der Startseite stehen unter „Kommende Fahrten“ alle veröffentlichten Fahrten bis zum Spieltag. Jede Fahrt zeigt ihre Phase:</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li><span class="{{ $chip }}">Angekündigt</span> – die Buchung startet noch nicht; auf der Fahrtseite läuft ein Countdown.</li>
                    <li><span class="{{ $chip }}">Vorabbuchung</span> – nur für Vorstand und VIPs (vom Fanclub festgelegt), meist nur das eigene Ticket.</li>
                    <li><span class="{{ $chip }}">Mitgliederphase</span> – alle freigeschalteten Mitglieder buchen, aber nur Tickets für Mitglieder.</li>
                    <li><span class="{{ $chip }}">Offen für Nichtmitglieder</span> – Restplätze auch für Personen, die nicht Mitglied sind (mit Aufpreis).</li>
                    <li><span class="{{ $chip }}">Buchung geschlossen</span> – Buchungsschluss erreicht.</li>
                </ul>
                <p>Alle Mitglieder bekommen zum Buchungsstart gleichzeitig Zugriff. Läuft der Countdown ab, erscheint „Jetzt geöffnet – Seite neu laden“.</p>

                <h3 class="text-lg font-semibold">Tickets bestellen</h3>
                <ul class="ml-5 list-disc space-y-1">
                    <li>Jedes Ticket enthält einen Busplatz; der Preis „inkl. Bus“ ist der Gesamtpreis.</li>
                    <li>Je Ticket: Vorname, Nachname, „E-Mail für das digitale Ticket“, Kategorie und „Mitglied“ Ja/Nein. Mit „+ Ticket hinzufügen“ bestellst du für weitere Personen.</li>
                    <li>Höchstens 10 Tickets je Fahrt und Mitglied, mehr nur auf Anfrage beim Vorstand. Freie Busplätze ohne Ticket („+ Busplatz ohne Ticket“) gibt es, wenn der Bus mehr Plätze hat als Tickets.</li>
                    <li>„Freie Plätze, aktueller Stand“ aktualisiert sich alle 15 Sekunden. Plätze sind erst mit dem Absenden belegt, nicht beim Ausfüllen.</li>
                    <li>„Verbindlich bestellen“ schickt die Bestellung ab. Sie ist danach verbindlich und schreibgeschützt; eine Stornierung gibt es nicht.</li>
                </ul>
                <p><b>Je nach Fahrt</b> steht oben, wie vergeben wird:</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li><b>Festes Kontingent:</b> wer zuerst bestellt. Deine Tickets sind „Vorgemerkt“ und mit der Zahlungsaufforderung bestätigt.</li>
                    <li><b>Mit Warteliste:</b> Ist eine Kategorie ausgebucht, kommen Tickets auf die Warteliste und rücken automatisch nach, wenn Plätze frei werden (du bekommst eine E-Mail). Bei mehreren Tickets wählst du „Alle Tickets zusammen auf die Warteliste“ (ihr bekommt nur gemeinsam Plätze) oder „Freie Tickets vormerken, den Rest auf die Warteliste“.</li>
                    <li><b>Ohne Kontingent:</b> Du stellst eine Ticketanfrage („Anfrage notiert“), der Vorstand teilt zu oder sagt ab.</li>
                </ul>

                <h3 class="text-lg font-semibold">Deine Bestellung</h3>
                <p>Auf der Fahrtseite steht unter „Deine Bestellung“ jede Position mit ihrem Status:</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li><span class="{{ $chip }}">Vorgemerkt</span> / <span class="{{ $chip }}">Anfrage notiert</span> / <span class="{{ $chip }}">Warteliste</span> / <span class="{{ $chip }}">Zugeteilt</span> – eingegangen, der Vorstand prüft („Prüfung durch den Vorstand läuft“).</li>
                    <li><span class="{{ $chip }}">Zahlung offen</span> – die Zahlungsaufforderung ist da: Betrag, Frist, Bankverbindung, Verwendungszweck und ein GiroCode für die Banking-App. Bitte als Verwendungszweck nur die angegebene Nummer verwenden. Das Geld geht direkt an den Fanclub.</li>
                    <li><span class="{{ $chip }}">Bezahlt</span> – der Kassenwart hat den Eingang vermerkt; du bekommst eine Bestätigung.</li>
                    <li><span class="{{ $chip }}">Ticket zugewiesen</span> – der Verein hat das Ticket auf die angegebene E-Mail-Adresse ausgestellt.</li>
                    <li><span class="{{ $chip }}">Abgelehnt</span>, <span class="{{ $chip }}">Abgabe beantragt</span>, <span class="{{ $chip }}">Abgegeben</span>, <span class="{{ $chip }}">Zurückgezogen</span> – siehe unten.</li>
                </ul>
                <p>Bitte überweise erst nach der Zahlungsaufforderung.</p>

                <h3 class="text-lg font-semibold">Später noch etwas ändern</h3>
                <ul class="ml-5 list-disc space-y-1">
                    <li><b>Nachbuchen:</b> „Tickets oder Busplätze nachbuchen“ unter deiner Bestellung. Nachgebuchtes bekommt eine eigene Zahlungsaufforderung (Verwendungszweck mit „-2“, „-3“ …).</li>
                    <li><b>E-Mail für das Ticket ändern:</b> „ändern“ an der Position, bis das Ticket zugewiesen ist.</li>
                    <li><b>Anfrage oder Warteliste zurückziehen:</b> „Zurückziehen“, wirkt sofort.</li>
                    <li><b>Ticket wieder abgeben:</b> „Wieder abgeben“ beantragt die Abgabe; der Vorstand bestätigt sie und regelt eine Erstattung direkt mit dir.</li>
                </ul>
            </div>
        </details>

        {{-- Non-members --}}
        <details id="non-member"{{ in_array('non-member', $open, true) ? ' open' : '' }} class="card">
            <summary class="cursor-pointer text-2xl font-display font-bold">{{ $sections['non-member'] }}</summary>
            <div class="mt-3 grid gap-3">
                <p>Auch ohne Mitgliedschaft im Fanclub kannst du mitfahren, wenn der Fanclub dir Zugang gegeben hat („Nichtmitglied“ unter „Menü“).</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li>Zuerst buchen die Mitglieder. Du kannst buchen, sobald die Restplätze für Nichtmitglieder freigegeben sind – zu einem festen Zeitpunkt (Countdown auf der Fahrtseite) oder sobald der Vorstand sie freigibt.</li>
                    <li>Für Tickets und Busplätze von Nichtmitgliedern gilt ein Aufpreis; er steht auf der Fahrtseite und ist im Preis enthalten.</li>
                    <li>Bestellen, bezahlen, nachbuchen und abgeben funktionieren wie bei Mitgliedern (siehe „Für Mitglieder“).</li>
                    <li>Bist du doch Mitglied des Fanclubs? Dann wende dich an den Vorstand; er kann das in deinem Zugang ändern.</li>
                </ul>
            </div>
        </details>

        {{-- Treasurer --}}
        <details id="treasurer"{{ in_array('treasurer', $open, true) ? ' open' : '' }} class="card">
            <summary class="cursor-pointer text-2xl font-display font-bold">{{ $sections['treasurer'] }}</summary>
            <div class="mt-3 grid gap-3">
                <p>Als Kassenwart vermerkst du, welche Überweisungen eingegangen sind. Die Rolle vergibt ein Fanclub-Admin unter Mitglieder; auch Admins haben sie nur, wenn das Häkchen „Kassenwart“ gesetzt ist. Für die Kasse brauchst du die Zwei-Faktor-Anmeldung.</p>
                <ol class="ml-5 list-decimal space-y-1">
                    <li>„Menü“ → „Kasse“. Die Übersicht zeigt je Fahrt, wie viele Zahlungsaufforderungen offen sind, und die Bankverbindung des Fanclubs (nur lesbar).</li>
                    <li>Fahrt öffnen. „Offen“ zeigt nur Bestellungen mit offenen Zahlungen, „Alle“ alles.</li>
                    <li>Je Zahlungsaufforderung gibt es ein Euro-Zeichen: grau = offen, grün = bezahlt. Den Verwendungszweck (z. B. <code>2026-0042</code> oder <code>2026-0042-2</code>) mit dem Kontoauszug abgleichen und auf das graue Euro-Zeichen klicken, dann „Als bezahlt vermerken“. Der Besteller bekommt eine Zahlungsbestätigung.</li>
                </ol>
                <ul class="ml-5 list-disc space-y-1">
                    <li>Die Bestellung zeigt zusammengefasst <span class="{{ $chip }}">€ Zahlung offen</span>, <span class="{{ $chip }}">€ teilweise bezahlt</span> oder <span class="{{ $chip }}">€ bezahlt</span>. <span class="{{ $chip }}">überfällig</span> heißt: Frist abgelaufen, noch nicht bezahlt.</li>
                    <li>Versehen? Klick auf das grüne Euro-Zeichen nimmt den Eingang zurück, solange die Tickets noch nicht zugewiesen sind. Die Bestätigungsmail hat der Besteller dann schon bekommen.</li>
                    <li>Zahlungsaufforderungen verschicken und die Bankverbindung ändern können nur Fanclub-Admins.</li>
                </ul>
            </div>
        </details>

        {{-- Fanclub admins --}}
        <details id="admin"{{ in_array('admin', $open, true) ? ' open' : '' }} class="card">
            <summary class="cursor-pointer text-2xl font-display font-bold">{{ $sections['admin'] }}</summary>
            <div class="mt-3 grid gap-3">
                <p>Den Admin-Bereich erreichst du über „Menü“ → „Admin-Bereich“ (mit Zwei-Faktor-Anmeldung). Wir empfehlen mindestens zwei Admins.</p>

                <h3 class="text-lg font-semibold">Mitglieder</h3>
                <ul class="ml-5 list-disc space-y-1">
                    <li><b>Mitgliederliste (Abgleich):</b> Namen und optional E-Mail-Adressen eurer Mitglieder, als CSV aus Excel oder eingefügt. Wer sich mit einer Adresse von der Liste anmeldet, ist sofort als Mitglied freigeschaltet; optional geht eine Begrüßungsmail raus. Mit den Namen werden außerdem die Mitglieder-Tickets geprüft.</li>
                    <li><b>Mitglieder verwalten:</b> offene Registrierungen „als Mitglied“ oder „als Nichtmitglied“ freigeben oder ablehnen. Je Zugang die Rollen Admin und Kassenwart, „Mitglied“ Ja/Nein und die Vorabbuchung (Vorstand/VIP) setzen; „Zugang sperren“ bei Bedarf.</li>
                    <li><b>Tarif und Zugänge:</b> Das Admin-Dashboard zeigt euren Tarif, bei der Demo das Enddatum, und wie viele Zugänge belegt sind. Es zählen alle aktiven und wartenden Zugänge (Mitglieder, Nichtmitglieder, Admins); gesperrte und abgelehnte nicht. Ist die Größe erreicht, kann sich niemand Neues mehr registrieren, bestehende Zugänge funktionieren weiter. Bei 90 % und 100 % bekommt ihr eine E-Mail. Mehr Zugänge gibt es beim Plattform-Betreiber; Platz schafft auch das Sperren nicht mehr aktiver Zugänge.</li>
                </ul>

                <h3 class="text-lg font-semibold">Fahrten anlegen</h3>
                <ul class="ml-5 list-disc space-y-1">
                    <li>„Fahrten verwalten“ → „Neue Fahrt anlegen“: Gegner, Spielort, Datum, Anstoß (darf noch offen sein), Treffpunkt. Als „Entwurf“ ist die Fahrt für Mitglieder unsichtbar, „Veröffentlicht“ zeigt sie an.</li>
                    <li><b>Buchungstermine:</b> Vorabbuchung (Vorstand/VIP, mit Vorab-Limit), Buchungsstart für alle Mitglieder, Freigabe für Nichtmitglieder (oder „Nur manuell durch den Admin“, dann Knopf „Jetzt für Nichtmitglieder freigeben“) und Buchungsschluss – als festes Datum oder „X Tage vor dem Spiel um HH:MM“, Uhrzeiten im 30-Minuten-Takt. Vorgaben dafür stehen unter Einstellungen. Beim Buchungsstart können Zeiten mit „belegt“ markiert sein: Dann starten schon zu viele andere Buchungen, bitte nehmt eine freie Zeit.</li>
                    <li><b>Vergabemodus:</b> „Festes Kontingent“, „… mit Warteliste“ oder „Ohne Kontingent“ (ihr teilt selbst zu; empfohlen für Top-Spiele).</li>
                    <li><b>Kategorien und Bus:</b> Anzahl und Ticketpreis je Kategorie, Busplätze gesamt und Buspreis. Busplätze über die Ticketzahl hinaus sind „Nur Bus“ buchbar.</li>
                </ul>

                <h3 class="text-lg font-semibold">Bestellungen bearbeiten</h3>
                <p>„Bestellungen“ an der Fahrt zeigt oben die Belegung, die offenen Aufgaben („Zu prüfen“, „Zahlung offen“, „Abgabe beantragt“, jeweils anklickbar als Filter) und die Exporte. Je Bestellung siehst du:</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li><span class="rounded bg-green-50 px-1.5 py-0.5 text-[13px] font-semibold text-green-800">Abgleich: Treffer</span>, <span class="{{ $chip }}">Ähnlich</span> oder <span class="{{ $chip }}">Kein Treffer</span> – automatischer Vergleich der Namen auf Mitglieder-Tickets mit der Mitgliederliste (das schlechteste Ergebnis der Bestellung). Nur ein Vorschlag: Bei „Ähnlich“ steht der gefundene Name der Liste dabei.</li>
                    <li><span class="rounded bg-amber-50 px-1.5 py-0.5 text-[13px] font-semibold text-amber-900">Zu prüfen</span> mit Knopf „Als gültig markieren“ – die Bestellung ist noch nicht von einem Admin bestätigt. Erst danach (<span class="rounded bg-green-50 px-1.5 py-0.5 text-[13px] font-semibold text-green-800">Gültig</span>) ist eine Zahlungsaufforderung möglich. Nach einer Nachbuchung steht sie wieder auf „Zu prüfen“.</li>
                    <li>Je Position den Status (wie bei „Für Mitglieder“ beschrieben) und „Nichtmitglied“, falls zutreffend.</li>
                    <li><b>„Ist Nichtmitglied“ / „Ist Mitglied“</b> korrigiert die Angabe „Mitglied“ eines Tickets, z. B. wenn der Abgleich „Kein Treffer“ zeigt; der Preis wird mit bzw. ohne Aufpreis neu berechnet. Nur bis zur Zahlungsaufforderung möglich.</li>
                    <li>Bei Anfragen und Warteliste: „Zuteilen“ bzw. „Nachrücken“, „Warteliste“, „Ablehnen“. Wollte der Besteller Tickets „nur zusammen“, rückt die Gruppe nur ganz nach; „Gruppe auflösen“ nur nach Rücksprache.</li>
                    <li>Bei „Abgabe beantragt“: „Abgabe bestätigen“ oder „Abgabe ablehnen“. Eine Erstattung regelt ihr außerhalb der Plattform.</li>
                </ul>
                <p><b>Massenaktionen:</b> Bestellungen links anhaken (oder „Alle“), oben unter „Aktion für … ausgewählte“ wählen und „Ausführen“. Unpassende Bestellungen werden übersprungen.</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li><b>Als gültig markieren</b></li>
                    <li><b>Zahlungsaufforderung senden</b> mit „Zahlbar bis“ (Vorschlag aus den Einstellungen, höchstens bis zum Spieltag). Nur für gültige Bestellungen; der Besteller bekommt Betrag, Bankverbindung, Verwendungszweck und GiroCode per E-Mail. Ohne Bankverbindung unter Einstellungen ist die Aktion gesperrt.</li>
                    <li><b>Als bezahlt markieren</b> – nur für Kassenwarte (siehe „Für Kassenwarte“).</li>
                    <li><b>Als zugewiesen markieren</b>, sobald der Verein die Tickets ausgestellt hat.</li>
                    <li><b>Abgabe bestätigen</b></li>
                    <li><b>Absage senden</b> – setzt offene Anfragen und Warteliste auf abgelehnt und schickt eine Mail; gebuchte und bezahlte Tickets bleiben.</li>
                    <li><b>Mail an Besteller</b> – freie Nachricht an die Login-E-Mail der Besteller.</li>
                </ul>
                <p><b>Exporte (CSV für Excel):</b> „Liste für den Verein“ (bezahlt oder alle Plätze; Vorname, Nachname, E-Mail, Kategorie) und „Busliste“. Alle Aktionen stehen im „Änderungsprotokoll“.</p>

                <h3 class="text-lg font-semibold">Einstellungen</h3>
                <p>Vorgaben für neue Fahrten (Kategorien, Buchungstermine, Aufpreis), Bankverbindung und Zahlungsfrist, Angaben für die Datenschutzerklärung und die Anonymisierung nach dem Spiel, Farbschema und Logo. Jede Änderung der Bankverbindung geht sofort per E-Mail an alle Admins.</p>
            </div>
        </details>
    </div>
</x-layouts.app>
