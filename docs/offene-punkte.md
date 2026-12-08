# Offene Punkte

Sammelliste aller offenen Wünsche und Aufgaben (Stand 05.12.2026). Punkte, die schon an anderer Stelle ausführlich stehen, sind hier nur verlinkt. Erledigtes abhaken und mit Datum versehen, nicht löschen.

## Dringend

- [ ] **Mail-Anbieter ersetzen (Brevo).** Brevo schreibt in Transaktionsmails jeden Link auf die eigene Tracking-Domain `sendibt3.com` um und setzt ein Öffnungs-Pixel; GMX stuft deshalb alle Mails als Spam ein (`junk:10`), obwohl SPF, DKIM und DMARC bestehen (geprüft 04.12.2026 an Anmeldecode und Freischaltungsmail). Das widerspricht auch dem Grundsatz „keine externen Tracker“. Die Wahl von Brevo war ein Fehler: Das erzwungene Tracking wurde vor der Empfehlung nicht geprüft.
  - Vergleich: `docs/mail-anbieter-vergleich.md` (05.12.2026). **Entschieden am 05.12.2026: Scaleway Transactional Email** (eigener Mailserver auf dem vServer verworfen). Umstellung zusammen mit dem Domainwechsel, Schritte im Vergleichsdokument; dabei Kontingent-Erhöhung beantragen und vor dem Umschalten Probeversand an GMX, Web.de, T-Online, Gmail und Outlook.
  - [x] Zwischenschritt: Anfrage beim Brevo-Support, Tracking ganz abzuschalten. **Abgelehnt am 07.12.2026** (Ticket #5713784): Tracking, Abmeldelink und List-Unsubscribe lassen sich für unser Konto nicht abschalten. Damit ist die Bedingung für den Wechsel erfüllt. Angebotene Alternativen und Bewertung: `docs/mail-anbieter-vergleich.md`.
  - Kriterien für den neuen Anbieter, **vor** der Empfehlung belegt (Doku oder Test, nicht Werbetext): Tracking (Öffnen, Klicks) für Transaktionsmails abschaltbar oder gar nicht vorhanden, keine Link-Umschreibung, kein List-Unsubscribe bei Transaktionsmails; Sitz und Server in der EU, AVV nach Art. 28; SMTP oder einfache API; eigene Domain mit DKIM/SPF; Preis bei ca. 5.000–50.000 Mails im Monat; Ruf der Versand-IPs (Zustellung bei GMX, Web.de, T-Online, Gmail, Outlook). Vor der Umstellung Probeversand an GMX und Gmail.
  - Danach: `.env` (Staging, Produktion), DNS beim Hoster (SPF, DKIM), Datenschutzerklärung (`LEGAL_MAIL_PROVIDER`), AVV/TOM, `docs/architektur.md`, `SERVER.md`, CLAUDE.md.
- [ ] **Domain auf `fanclub-ticketing.de` (ohne s) ändern.** Vorher klären: Domain registriert? Weiterleitung von `fanclubs-ticketing.de` per 301 nur bis zur Abschaltung (gekündigt). Betroffen: Plesk-Abonnement bzw. Domain-Alias, SSL-Zertifikate, Staging-Subdomain, `APP_URL`, Mail-Absender und Domain-Authentifizierung beim Mail-Anbieter (am besten zusammen mit dem Anbieterwechsel), DNS beim Hoster (SPF, DKIM, DMARC, MX), Impressum/Datenschutz, Deploy-Workflows und Doku (`SERVER.md`, CLAUDE.md, `produktion.md`). Links in schon versendeten Mails zeigen auf die alte Domain, deshalb Weiterleitung bis zur Abschaltung.
  - Stand 08.12.2026: Domain ist registriert, DNS beim Hoster. Alle Namen (`@`, `www`, `staging`, beliebige Subdomains) zeigen schon auf 37.218.255.177; für den Wechsel der Website ist **keine Hoster-Mail nötig**, nur für die Mail-Einträge. In Plesk ist die neue Domain noch nicht angelegt. Entschieden: **erst Website umstellen, danach Scaleway**.
  - **Alte Domain `fanclubs-ticketing.de` ist gekündigt** (Angabe 08.12.2026) und wird nach Ablauf des Vertragsjahres abgeschaltet. Genaues Datum steht in der Kündigungsbestätigung des Hosters: **hier eintragen**. Bis dahin darf nichts mehr von ihr abhängen (Website, Servername, Plesk, Deployments, Mail-Absender, Kontaktadressen). Danach kann jeder sie registrieren; deshalb vor dem Livegang fertig umstellen, damit keine echten Mitglieder Links oder Mails mit der alten Domain bekommen.
  - Weg (Staging am 08.12.2026 freigegeben, Produktion noch nicht): neue Domain und `staging.` im bestehenden Abonnement zusätzlich anlegen, mit denselben Docroots wie bisher. Verzeichnisse und Cronjobs bleiben (der alte Name im Pfad ist nur intern und hängt nicht an der Domain). Nicht das Abonnement umbenennen: `current`, `storage` und `.env` sind absolute Symlinks, Cronjobs und Secrets enthalten den Pfad.
    1. Staging: Subdomain anlegen, PHP 8.4 und Einstellungen wie bisher, Zertifikat, Passwortschutz, `APP_URL`, Konfigurations-Cache neu; prüfen (Anmeldung, Links in Mails, Buchung).
    2. Produktion: ebenso für `@` und `www`, Passwortschutz bis zum Livegang.
    3. Alte Adressen per 301 mit Pfad auf die neuen leiten, solange die alte Domain noch läuft.
    3a. Servername `server.fanclubs-ticketing.de` auf `server.fanclub-ticketing.de` umstellen (DNS zeigt schon auf den Server): Hostname und Plesk-Zertifikat, Deploy-Secrets `*_SSH_TARGET` und `*_SSH_KNOWN_HOSTS`, Lesezeichen, `SERVER.md`. Betrifft den ganzen Server, eigene Freigabe nötig.
    4. Antwortzeit-Log und FPM-Status für die neuen Adressen (`docs/performance.md`), Doku, `.env.*.example`, `SERVER.md`.
    5. Mails kommen bis zur Umstellung auf Scaleway weiter von `noreply@fanclubs-ticketing.de` über Brevo.
  - Ziel: **eine** Support-Mail an den Hoster mit allen DNS-Einträgen. Reihenfolge: (1) Domain bestätigt, (2) Mail-Anbieter-Konto anlegen und neue Domain dort hinzufügen (liefert DKIM, Return-Path, SPF), (3) Domain in Microsoft 365 hinzufügen (liefert Bestätigungs-TXT, MX, Autodiscover; prüfen, ob die DKIM-CNAMEs schon vor der TXT-Bestätigung angezeigt werden), (4) vollständige Liste erstellen: A/AAAA für `@`, `www`, `staging`; SPF mit Mail-Anbieter und Microsoft; DKIM beider Dienste; Return-Path-CNAME; DMARC; MX und Autodiscover für M365; bei der alten Domain Brevo-Einträge nach der Umstellung entfernen. Plesk (Domain, Let's-Encrypt-Zertifikate) und `.env` selbst.
  - Beim Hoster nachfragen, ob DNS-Selbstverwaltung im Kundenmenü möglich ist; dann entfallen künftige Support-Mails. DNS nicht nach Plesk holen (Ausfall des vServers würde auch DNS und Mailzustellung treffen).

## Betrieb

- [ ] **Performance und Lasttest** (Diagnose 05.12.2026, Details: `docs/performance.md`). Befund: Der Server liegt im Leerlauf (Load 0,2, RAM frei), es gibt keine 5xx-Fehler, keine Sperrkonflikte und keinen Queue-Stau. Der minütliche Cron erzeugt keine Spitzen. Die Hänger beim Testen kommen also nicht von zu schwacher Hardware. Wahrscheinliche Ursachen sind Warten auf Mails (Login-Code synchron über Brevo, GMX-Spam), Deploys während des Testens und Apache-Neustarts durch Plesk. Belegen lässt sich das nicht, weil die Logs keine Antwortzeiten enthalten.
  - [x] Messbarkeit hergestellt (05.12.2026): Slow-Query-Log ab 0,5 s, Antwortzeit je Anfrage in `~/logs/timing_log`, FPM-Status (`fct-fpm-status`, root), `sysstat` minütlich. Details in `docs/performance.md` → M1–M4.
  - [ ] Vom Nutzer: Uhrzeit, Umgebung und Seite des nächsten Hängers notieren, dann Logs auswerten.
  - Vor dem Livegang: statische Dateien direkt über nginx mit langen Cache-Headern, `innodb_buffer_pool_size` 1 GB, FPM-Pools nach Lasttest dimensionieren (Staging klein).
  - [x] Lasttest-Werkzeuge gebaut (05.12.2026): `app:loadtest-seed`/`-report`/`-cleanup` und k6-Skripte unter `loadtest/` (Bedienung `loadtest/README.md`), lokal erprobt.
  - [ ] Lasttest gegen Staging ausführen, Szenarien S0–S6 in `docs/performance.md`. Vorher: Hoster-Fragen, Termin abends unter der Woche, Deploy-Stopp, Fail2Ban-Ausnahme, Mitschnitt auf dem Server (Freigabe nötig). Ergebnis legt die Obergrenze für das Startzeit-Raster fest.
  - Code-Kandidaten nach dem Test: Belegung für die Freiplatz-Abfrage kurz cachen und Intervall streuen, Session- und Rate-Limiter-Schreibzugriffe je Abfrage vermeiden, Login-Code nicht synchron per SMTP.
  - Hardware: vorerst nicht aufrüsten; nach dem Lasttest entscheiden. Beim Hoster klären, ob die 4 vCPU garantiert sind und was ein Upgrade kostet.

- [ ] **Postfächer `info@` und `support@` über Microsoft 365 (Konto der CUADRUM)**, Umsetzung später (entschieden 04.12.2026). Zwei freigegebene Postfächer ohne Lizenz; MX, SPF, Autodiscover und DKIM beim Hoster per Support-Anfrage. Danach im Code: Kontaktadressen (Absage-Mail, Datenschutz) auf die Postfächer, `SUPPORT_EMAIL` (heute übergangsweise `info@cuadrum.de` bzw. Firmenadresse) auf `support@`, `Reply-To: support@` für Mails von `noreply@`. Schritte im Detail: `docs/produktion.md` → „Livegang“. Erst nach der Entscheidung zur Domain (`fanclub-ticketing.de`) einrichten, sonst doppelte Arbeit; den SPF-Eintrag mit dem neuen Mail-Anbieter abstimmen.

## Funktionen

- [x] **Rolle „Kassenwart“ und Bezahlt-Markierung** – umgesetzt 05.12.2026 (Kasse unter `/{slug}/kasse`, Details in CLAUDE.md → Code-Konventionen). Annahme bestätigt durch Umsetzung: Support-Sitzungen können „bezahlt“ nicht setzen. Vorstand/VIP bleiben vorerst Auswahlliste „Vorabbuchung“ (eine Stufe je Person), keine Kästchen.
  - Neue Rolle je Mitgliedschaft. Der Kassenwart sieht die Bestellübersicht der Fahrten und kann dort nur den Zahlungseingang vermerken (Flag „bezahlt“), sonst nichts ändern.
  - Der Fanclub-Admin vergibt die Rolle, hat sie aber nicht automatisch. Bezahlt setzen darf ein Admin nur, wenn er sich die Rolle selbst gibt. Folge: Die heutige Massenaktion „Als bezahlt markieren“ ist dann nur noch für Kassenwarte sichtbar.
  - Jede Bestellung zeigt den Bezahlt-Status als Symbol (Euro-Zeichen, z. B. grau = offen, grün = bezahlt), per Klick setzbar für Kassenwarte; protokolliert im Audit-Log.
  - Rollen in der Mitgliederverwaltung als Kästchen nebeneinander statt Auswahlliste (Admin, Kassenwart; prüfen, ob Vorstand/VIP dazukommen).
  - Entschieden 05.12.2026:
    - „Bezahlt“ **je Zahlungsaufforderung** (Verwendungszweck, z. B. `2026-0042` und `2026-0042-2`): ein Euro-Symbol je Zahlungsaufforderung, die Bestellung zeigt zusammengefasst offen/teilweise/bezahlt. Passt zum späteren Kontoauszug-Abgleich. Die Zahlungsbestätigung an das Mitglied bleibt.
    - Der Kassenwart sieht die Bestellübersicht mit den Zahlungsaufforderungen und **die Bankverbindung lesend**. Ändern der Bankverbindung, Zahlungsaufforderungen versenden und alle anderen Aktionen bleiben beim Admin.
    - **2FA Pflicht** wie bei Admins.
    - **Rücknahme** von „bezahlt“ durch den Kassenwart möglich, solange die Tickets noch nicht zugewiesen sind; im Änderungsprotokoll vermerkt (die Zahlungsbestätigung ist dann schon verschickt).
  - Annahme (bei Umsetzung bestätigen): In Support-Sitzungen kann „bezahlt“ nicht gesetzt werden (Geldeingang ist Sache des Fanclubs).
  - Bezug: `docs/idee-abo-und-support.md` (Rolle Kassierer in der Abo-Stufe Standard).
- [ ] **Mailtexte durch den FCA bearbeitbar** (notiert 05.12.2026). Der FCA soll die Inhalte einiger Systemmails anpassen können. Welche Mails, entscheiden wir später. Beim Umsetzen beachten: Vorlage mit Platzhaltern (z. B. Name, Fahrt, Betrag) statt freiem HTML; Pflichtangaben (Login-Code, Zahlungsdaten, GiroCode, Rechtliches im Fuß) bleiben fest; HTML- und Textteil aus derselben Vorlage, alles escaped; Vorschau und „auf Standard zurücksetzen“; Änderungen im Audit-Log. Vorbild: der änderbare Text der Absage-Mail (`order.declined`).
- [x] **Kontomenü und „Mein Konto“** – umgesetzt 05.12.2026: Klick auf den Namen in der Kopfzeile zeigt E-Mail-Adresse, Rolle(n) im aktuellen Bereich, laufende Support-Sitzung, „Mein Konto“ und Abmelden; die Seite „Mein Konto“ zeigt Zugänge und Rollen in allen Fanclubs, den 2FA-Status und angemeldete Geräte mit „Auf allen anderen Geräten abmelden“.
- [ ] **E-Mail-Adresse ändern** (notiert 05.12.2026): bisher nicht möglich, weder durch das Mitglied noch durch Admins. Beim Umsetzen: Bestätigung per Code an die neue Adresse, Hinweis an die alte, Audit-Log; Plattform-Konten (Firmenadressen) gesondert.
- [x] **Menü, Hilfe und Support** – umgesetzt 05.12.2026: Knopf „Menü“ statt Name/Abmelden (Über mich, Admin-Bereich/Kasse je nach Rolle, Hilfe, Support, Abmelden); „Mein Konto“ heißt jetzt „Über mich“. Online-Hilfe `/hilfe` (öffentlich) mit Anleitungen für Anmeldung, Mitglieder, Nichtmitglieder, Kassenwarte und Fanclub-Admins inkl. Bestellübersicht (Abgleich, Zu prüfen/Gültig, Status, Ist Mitglied/Nichtmitglied, Massenaktionen, Exporte). Support-Formular nur angemeldet, Mail an `SUPPORT_EMAIL`.
- [x] **`SUPPORT_EMAIL` auf Staging und Produktion setzen** – übergangsweise erledigt 05.12.2026: Staging an die persönliche Firmenadresse, Produktion an `info@cuadrum.de` (jeweils nur in der Server-`.env`).
  - [ ] **Umstellen auf `support@` der neuen Plattform-Domain**, zusammen mit dem Domainwechsel (`fanclub-ticketing.de`) und der Einrichtung der Postfächer (siehe „Dringend“ und „Betrieb“): `SUPPORT_EMAIL` in beiden Server-`.env` ändern, danach `artisan config:cache`.
- [ ] **Hilfe an den Funktionen** (später): Info-Icons `<x-info-tip>` direkt an Abzeichen und Massenaktionen der Bestellübersicht mit Verweis auf die Hilfe. Außerdem prüfen: „Zu prüfen“ neben dem Knopf „Als gültig markieren“ ist ohne Erklärung missverständlich; feste Texte „Auswärtsfahrten“ (Fanclub-Startseite, Begrüßungsmail, Plattform-Startseite) neutral als „Fahrten“.
- [x] **Tarif und Größe je Fanclub** – umgesetzt 05.12.2026: Tarife Demo (30 Tage), Basis, Premium, kostenfrei; Größe 200/500/2.000/individuell = Obergrenze der Zugänge (aktiv und wartend, inkl. Admins). Volle Fanclubs sperren neue Zugänge, Mails bei 90 % und 100 %, Demo-Ende nur als Hinweis (Mail an Plattform-Admins 7 Tage vorher und bei Ablauf, Sperre manuell). Details in CLAUDE.md → Plattform-Verwaltung.
  - [ ] **Premium** erst mit der Banking-Anbindung (Stufe 2 unten); bis dahin im Formular nicht wählbar. Funktionssperren je Tarif (`hasFeature()`) gibt es noch nicht.
  - [ ] Offen: Erinnerung an den Fanclub selbst vor Demo-Ende? Automatische Sperre nach Demo-Ende? (bewusst noch manuell)
- [ ] **Navigation überarbeiten** (Mitglieder-, Admin- und Plattformbereich). Konkrete Wünsche noch sammeln.
- [x] **Farbschema per Auswahlliste** wählen (Plattform-Admin und Fanclub-Admin) – umgesetzt 05.12.2026: Auswahlliste mit Live-Vorschau (Kopfzeile, Knopf, Akzent) statt Radio-Karten.
- [x] **Fanclub-Logo hochladen** – umgesetzt 05.12.2026: PNG/JPG bis 1 MB (kein SVG), serverseitig mit GD neu kodiert und auf höchstens 256 px verkleinert, privat in `storage`, Anzeige klein in der Kopfzeile aller Fanclub-Seiten und groß auf Anmeldung/Code/Registrierung. Hochladen durch Fanclub-Admin und Plattform-Admin mit Pflicht-Häkchen zu den Nutzungsrechten (protokolliert), Löschung mit dem Fanclub.
- [ ] **Fanclub-Logo in Mails** (Variante C, zurückgestellt 05.12.2026): erst nach dem Wechsel des Mailversands (Scaleway) entscheiden; nur eingebettet (CID), keine externen Bilder.
- [ ] **Nutzungsbedingungen: Rechte am Logo.** Der Fanclub sichert zu, das hochgeladene Logo verwenden zu dürfen (beim Hochladen bestätigt); in die Nutzungsbedingungen aufnehmen.
- [ ] **Nutzungsbedingungen/AGB, die Fanclub-Admins annehmen müssen.** Beim ersten Admin-Login bzw. bei neuer Fassung annehmen lassen (Version und Zeitpunkt je Admin speichern, im Audit-Log), ohne Annahme kein Zugriff auf den Admin-Bereich. Text: siehe `docs/produktion.md` → „Recht und Datenschutz“ (Vertrag/Nutzungsbedingungen CUADRUM ↔ Fanclub), vorher prüfen lassen.
- [ ] **Startzeit-Raster und Kapazität** (entschieden 01.12.2026): Termine nur im 30-Minuten-Raster; plattformweite Obergrenze je Fenster nur für den Buchungsstart der Mitglieder (Mitgliederzahl, anfangs ca. 2.000, konfigurierbar), volle Fenster ausgegraut ohne Namen anderer Fanclubs. Die Obergrenze kommt aus dem Lasttest (`docs/performance.md`); nach grober Rechnung sind 2.000 auf der heutigen Hardware knapp.

## Später: Banking

- [ ] Stufe 1: Kontoauszug-Export einlesen (CSV der gängigen Banken, camt.053) mit automatischem Abgleich über den Verwendungszweck (Bestellnummer), Vorschläge zur Bestätigung durch den Kassenwart.
- [ ] Übergang (optional): Abruf per FinTS über Hibiscus Payment-Server auf eigenem Banking-vServer; vorher klären, ob das ein registrierungspflichtiger Kontoinformationsdienst (ZAG) ist.
- [ ] Stufe 2: automatischer Abgleich über einen PSD2-Anbieter (z. B. finAPI, Tink), voraussichtlich als Premium-Stufe.
- Details: `docs/idee-bankabruf.md`, `docs/idee-abo-und-support.md`.

## Bereits an anderer Stelle geführt

- Vor dem Livegang (Technik-Header, `noindex`, DMARC, Uptime-Check, Testdaten, Abnahme): `docs/produktion.md` → „Livegang“ und „Abnahme hinter dem Passwort“.
- Recht und Datenschutz (Datenschutzerklärung prüfen lassen, AVV, TOM, Verzeichnis der Verarbeitungstätigkeiten, BFSG): `docs/produktion.md` → „Recht und Datenschutz“.
- Sicherung außerhalb des Servers: `docs/produktion.md` → „Vorbedingungen“.
- Abo, Testphase, Abrechnung: `docs/idee-abo-und-support.md`.
- [x] `docs/architektur.md` um Fanclub-Löschung und Kassenwart ergänzt (05.12.2026).
