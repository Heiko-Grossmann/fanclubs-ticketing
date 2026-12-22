@php
    /** @var \App\Models\Fanclub|null $fanclub */
    $fanclub = $fanclub ?? null;
    $o = config('legal.operator');
    $controller = $fanclub?->legalContact();
    $retentionMonths = $fanclub?->anonymizeAfterMonths() ?? \App\Models\Fanclub::DEFAULT_ANONYMIZE_AFTER_MONTHS;
@endphp
<x-layouts.app title="Datenschutz">
    <article class="prose-legal mx-auto max-w-3xl">
        <h1 class="text-4xl">Datenschutzerklärung</h1>

        @if (config('legal.privacy_draft'))
            <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900" role="note">
                Entwurf, rechtlich noch nicht geprüft. Stand {{ config('legal.privacy_updated') }}.
            </p>
        @endif

        <h2>1. Wer ist verantwortlich?</h2>
        <p>
            Über {{ config('app.name') }} vergeben Fanclubs Fahrten zu Fußballspielen an ihre Mitglieder.
            Für die Daten, die du bei einem Fanclub angibst (Mitgliedschaft, Bestellungen, Ticketdaten), ist der <b>jeweilige Fanclub</b> verantwortlich.
            Der Betreiber der Plattform verarbeitet diese Daten nur in seinem Auftrag (Auftragsverarbeitung nach Art. 28 DSGVO).
        </p>
        @if ($fanclub)
            <p>
                Verantwortlich für {{ $fanclub->name }}:<br>
                @if ($controller)
                    <b>{{ $controller['name'] }}</b><br>
                    {!! nl2br(e($controller['address'])) !!}<br>
                    E-Mail: <a href="mailto:{{ $controller['email'] }}">{{ $controller['email'] }}</a>
                    @if ($controller['privacy_contact'] !== '')
                        <br><br>Datenschutz-Kontakt:<br>{!! nl2br(e($controller['privacy_contact'])) !!}
                    @endif
                @else
                    <b>{{ $fanclub->name }}</b> (der Fanclub hat seine Kontaktdaten noch nicht hinterlegt; bitte wende dich an den Vorstand)
                @endif
            </p>
        @endif
        <p>
            Betreiber der Plattform und verantwortlich für die Plattform selbst (Konten, Anmeldung, Anfragen neuer Fanclubs, Server-Protokolle):<br>
            {{ $o['name'] }}, {{ $o['street'] }}, {{ $o['city'] }}, E-Mail: <a href="mailto:{{ config('legal.contact_email') }}">{{ config('legal.contact_email') }}</a>
            (<a href="{{ route('imprint') }}">Impressum</a>).
        </p>

        <h2>2. Welche Daten wir verarbeiten und wozu</h2>
        <ul>
            <li><b>Konto und Anmeldung:</b> Vorname, Nachname, E-Mail-Adresse. Die Anmeldung erfolgt mit einem Einmalcode per E-Mail; gespeichert wird nur ein Prüfwert des Codes. Für Admins zusätzlich ein Schlüssel für die Zwei-Faktor-Anmeldung (verschlüsselt).</li>
            <li><b>Zugang zum Fanclub:</b> Status des Zugangs, Rolle, ob du Mitglied des Fanclubs bist, ggf. Vorabberechtigung (Vorstand/VIP).</li>
            <li><b>Mitgliederliste:</b> Der Fanclub kann seine Mitgliederliste mit Vor- und Nachname und, falls vorhanden, E-Mail-Adresse hinterlegen. Mit den Namen wird geprüft, ob Tickets an Mitglieder gehen; wer sich mit einer hinterlegten Adresse anmeldet, ist ohne gesonderte Freigabe als Mitglied freigeschaltet. Der Fanclub kann hinterlegte Adressen einmalig per E-Mail über die Plattform informieren.</li>
            <li><b>Bestellungen:</b> je Ticket Vorname, Nachname, E-Mail-Adresse für das digitale Ticket, Kategorie und ob die Person Mitglied ist; je Busplatz Vorname und Nachname; optional eine Kontaktadresse oder Telefonnummer für Rückfragen. Ermäßigungsgründe, Geburtsdaten, Anschriften oder Gesundheitsdaten fragen wir nicht ab.</li>
            <li><b>Zahlung:</b> Du überweist direkt auf das Konto des Fanclubs. Die Plattform speichert nur Betrag, Verwendungszweck (Bestellnummer), Frist und ob die Zahlung eingegangen ist, keine Bank- oder Kartendaten von dir.</li>
            <li><b>Änderungsprotokoll:</b> Aktionen der Admins und Änderungen an Bestellungen (z. B. geänderte Ticket-E-Mail) werden mit Zeitpunkt protokolliert, um Abläufe nachvollziehen zu können.</li>
            <li><b>Supportanfragen und E-Mails an uns:</b> Wenn du das Support-Formular nutzt, erhalten wir per E-Mail deinen Namen, deine E-Mail-Adresse, den Fanclub, deine Rolle und deine Nachricht. In der Plattform selbst wird die Anfrage nicht gespeichert. Auch Antworten auf E-Mails der Plattform landen in unserem Support-Postfach. Bitte schicke uns nur, was wir zur Bearbeitung brauchen.</li>
            <li><b>Server-Protokolle:</b> Beim Aufruf der Seiten verarbeitet der Server technisch notwendige Daten (u. a. IP-Adresse, Zeitpunkt, aufgerufene Seite), um den Betrieb und die Sicherheit zu gewährleisten.</li>
        </ul>

        <h2>3. Rechtsgrundlagen</h2>
        <ul>
            <li>Art. 6 Abs. 1 lit. b DSGVO: Mitgliedschaft im Fanclub sowie Durchführung von Bestellung, Ticketvergabe und Busfahrt.</li>
            <li>Art. 6 Abs. 1 lit. c DSGVO: gesetzliche Aufbewahrungspflichten des Fanclubs (z. B. für Zahlungen).</li>
            <li>Art. 6 Abs. 1 lit. f DSGVO: sicherer Betrieb der Plattform, Schutz vor Missbrauch, Nachvollziehbarkeit von Admin-Aktionen, Beantwortung von Supportanfragen.</li>
        </ul>
        <p>Für Daten anderer Personen, die du als Ticketinhaber einträgst, bestätigst du bei der Bestellung, dass diese mit der Weitergabe einverstanden sind.</p>

        <h2>4. Wer die Daten erhält</h2>
        <ul>
            <li><b>Admins deines Fanclubs</b> (Vorstand) für Prüfung, Vergabe, Zahlung und Busliste.</li>
            <li><b>Der Fußballverein</b>, bei dem der Fanclub die Tickets bestellt: Vorname, Nachname, E-Mail-Adresse und Kategorie je Ticket, damit der Verein die Tickets personalisiert zuweisen kann.</li>
            <li><b>Hosting:</b> {{ config('legal.hoster') }}, als Auftragsverarbeiter.</li>
            <li><b>E-Mail-Versand:</b> {{ config('legal.mail_provider') ?: 'über einen Mailserver bzw. Versanddienst in der EU (wird vor dem Produktivstart benannt)' }}@if (config('legal.mail_fallback_provider')); bei einer Störung ersatzweise {{ config('legal.mail_fallback_provider') }}@endif, als Auftragsverarbeiter.</li>
            <li><b>Postfächer für Support und Kontakt:</b> {{ config('legal.mailbox_provider') }}, als Auftragsverarbeiter.</li>
        </ul>
        <p>
            Die Plattform und ihr E-Mail-Versand laufen in Rechenzentren in der EU. Für unsere Postfächer gilt: Microsoft speichert und verarbeitet die Daten
            nach eigenen Angaben grundsätzlich in der EU und den EFTA-Staaten. In Ausnahmefällen, zum Beispiel bei Fernzugriffen zur Störungsbehebung oder
            zur Abwehr von Angriffen, können Daten in Länder außerhalb der EU gelangen, insbesondere in die USA. Grundlage dafür sind der
            Angemessenheitsbeschluss zum EU-U.S. Data Privacy Framework (Art. 45 DSGVO), unter dem Microsoft zertifiziert ist, und die
            Standardvertragsklauseln der EU-Kommission (Art. 46 DSGVO).
        </p>
        @if (config('legal.mail_fallback_provider'))
            <p>
                Der Ersatzweg für den E-Mail-Versand gehört zum US-Konzern Amazon. Er wird nur genutzt, wenn der reguläre Versand gestört ist, und verarbeitet
                die E-Mails nach den Vertragsbedingungen des Anbieters in der EU, außer ein Gesetz verpflichtet ihn zu etwas anderem. Falls dabei Daten in die USA
                gelangen, sind auch hier das EU-U.S. Data Privacy Framework, unter dem Amazon Web Services zertifiziert ist, und die Standardvertragsklauseln
                die Grundlage.
            </p>
        @endif
        <p>Werbung, Tracking oder Analyse-Dienste setzen wir nicht ein.</p>

        <h2>5. Cookies und Schriften</h2>
        <p>
            Wir verwenden nur technisch notwendige Cookies: ein Sitzungs-Cookie für die Anmeldung und den Schutz von Formularen sowie,
            wenn du „Gerät merken“ wählst, ein Cookie, das dich bis zu 30 Tage angemeldet hält. Schriftarten werden vom eigenen Server geladen.
            Eine Einwilligung ist dafür nicht erforderlich (§ 25 Abs. 2 TDDDG).
        </p>

        <h2>6. Wie lange wir Daten speichern</h2>
        <ul>
            <li>Ticket- und Bestelldaten (Namen, E-Mail-Adressen, Kontaktdaten) werden {{ $retentionMonths }} {{ $retentionMonths === 1 ? 'Monat' : 'Monate' }} nach dem Spiel anonymisiert. Bestellnummern und Beträge bleiben für die Buchhaltung des Fanclubs erhalten.</li>
            <li>Abgelehnte Registrierungen werden nach 30 Tagen gelöscht, Einmalcodes für die Anmeldung nach 90 Tagen.</li>
            <li>Anfragen neuer Fanclubs, die nicht bearbeitet werden, werden nach 90 Tagen gelöscht (abgelehnte sofort).</li>
            <li>Personenbezogene Details im Änderungsprotokoll werden nach 90 Tagen entfernt, die Einträge selbst nach einem Jahr gelöscht.</li>
            <li>Technische Protokolldateien werden nach 14 Tagen gelöscht.</li>
            @if (config('legal.mail_fallback_provider'))
                <li>E-Mail-Adressen, an die der Ersatzweg für den E-Mail-Versand dauerhaft nicht zustellen kann, stehen dort auf einer Sperrliste, bis wir sie löschen.</li>
            @endif
            <li>Supportanfragen und E-Mails an uns löschen wir, sobald sie für die Bearbeitung nicht mehr nötig sind und keine gesetzliche Aufbewahrungspflicht besteht.</li>
            <li>Dein Konto und dein Zugang bestehen, bis du oder der Fanclub sie beendet. Einträge der Mitgliederliste pflegt und löscht der Fanclub.</li>
        </ul>

        <h2>7. Deine Rechte</h2>
        <p>
            Du hast das Recht auf Auskunft (Art. 15 DSGVO), Berichtigung (Art. 16), Löschung (Art. 17), Einschränkung der Verarbeitung (Art. 18),
            Datenübertragbarkeit (Art. 20) und Widerspruch gegen Verarbeitungen auf Grundlage berechtigter Interessen (Art. 21).
            Wende dich dafür an deinen Fanclub oder an den Betreiber; wir leiten Anfragen an den Verantwortlichen weiter.
        </p>
        <p>
            Du kannst dich außerdem bei einer Datenschutz-Aufsichtsbehörde beschweren, z. B. für den Betreiber:
            {{ config('legal.supervisory_authority') }}.
        </p>

        <p class="text-zinc-600">Stand: {{ config('legal.privacy_updated') }}</p>
    </article>
</x-layouts.app>
