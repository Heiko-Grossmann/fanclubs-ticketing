# CLAUDE.md – Fanclub-Ticketing

Diese Datei liest Claude Code bei jedem Start. Sie fasst alle fachlichen und technischen Entscheidungen zusammen.
Ausführlicher Projektplan: https://claude.ai/artifact/R4o67QxhWY7xRFFQbt9QH1
Klickbarer Prototyp (Referenz für Abläufe und Oberfläche): https://claude.ai/artifact/A6atmn2g3dveoQKkcQptH6

## Projekt in einem Satz

Mandantenfähige Web-Plattform, über die Fußball-Fanclubs (zuerst ein FC-Bayern-Fanclub, später weitere Vereine/Sportarten) Auswärtsfahrten mit Ticket und Busplatz an ihre Mitglieder vergeben. Betreiber: CUADRUM GmbH (Impressumsdaten in `config/legal.php`, Quelle cuadrum.de/de/impressum). Später Verkauf an andere Fanclubs als SaaS.

## Sprache und Kommunikation

- Antworten, Commit-Messages und UI-Texte auf Deutsch; Code, Bezeichner, Kommentare im Code auf Englisch.
- Nutzer ist erfahrener IT-Berater; direkt und knapp antworten, Annahmen kurz nennen, kritisch prüfen statt zustimmen.
- Vor Änderungen auf dem Server (SSH, Plesk) immer kurz bestätigen lassen. Keine Passwörter eingeben oder in Dateien schreiben, die eingecheckt werden.
- Nach Änderungen, die Komponenten, externe Dienste, Infrastruktur, Datenmodell oder Sicherheit betreffen, fragen, ob `docs/architektur.md` aktualisiert werden soll; der Nutzer entscheidet. Bei reinen UI-, Text- oder Bugfix-Änderungen nicht fragen.
- Wissen gehört ins Repo, nicht in den Chat: Am Ende jeder Aufgabe Ergebnisse, Entscheidungen und neue offene Punkte in CLAUDE.md, `docs/offene-punkte.md` bzw. das passende Dokument unter `docs/` eintragen und mit committen, damit jede neue Sitzung ohne Übergabe weiterarbeiten kann. Erledigte Punkte in `docs/offene-punkte.md` abhaken (mit Datum). Nur eine Sitzung ändert gleichzeitig Code; reine Recherchen dürfen parallel laufen und schreiben nur in `docs/`.

## Technik

| Bereich | Entscheidung |
| --- | --- |
| Framework | Laravel 13, PHP 8.4 |
| Frontend | Blade + Alpine.js 3 (per npm, in `resources/js/app.js`), Tailwind CSS 4, Vite, mobile-first. Livewire wurde am 02.12.2026 entfernt (keine Komponenten); bei Bedarf gezielt für Admin-Seiten wieder einführen, nie im Buchungsformular (Last am Buchungsstart). |
| Datenbank | MariaDB 11.8 LTS (bis Juni 2028) auf dem Server (seit 30.11.2026, Upgrade über Plesk) und lokal/CI (Image `mariadb:11.8`); Snapshot-Isolation ist aktiv; Befehle `mariadb`/`mariadb-dump` statt `mysql*` verwenden |
| Lokale Entwicklung | Windows 11 Pro + WSL2 + Docker, Laravel Sail |
| Repository | Privates GitHub-Repository, Deployment per Git |
| Tests | Pest (oder PHPUnit), Feature-Tests für alle Buchungsregeln und die Mandantentrennung |
| Queue/Scheduler | Datenbank-Queue, Scheduler per Plesk-Cronjob (`schedule:run` minütlich) |
| Mail | Scaleway Transactional Email (Paris) per SMTP, Absender `noreply@fanclub-ticketing.de` (Staging und Produktion seit 11.12.2026; vorher Brevo, Konto am 11.12.2026 gelöscht); lokal `MAIL_MAILER=log` |

Branding von Anfang an über Design-Variablen (Farben, Logo, Begriffe je Fanclub), damit später Themes je Fanclub/Sportart ohne Umbau möglich sind. Keine Vereinslogos/-namen als Marke im Produkt verwenden.

## Lokale Entwicklung

- Code liegt im WSL-Dateisystem: `~/code/fanclubs-ticketing` (Ubuntu-24.04), unter Windows erreichbar über `\\wsl.localhost\Ubuntu-24.04\home\heiko\code\fanclubs-ticketing`. Nicht nach `/mnt/c` verschieben (langsam).
- Auf Windows sind weder PHP noch Composer noch Node installiert; alles läuft über Sail: `./vendor/bin/sail up -d`, `sail artisan …`, `sail composer …`, `sail npm …`, `sail pest`.
- App: http://localhost:8000, Vite: Port 5173, MariaDB: Port 3306 (DB `fanclubs`, Tests in DB `testing`).
- Zeitzone `Europe/Berlin` (`APP_TIMEZONE`), Sprache `de`.
- Tests: Pest; Feature-Tests laufen gegen MariaDB mit `RefreshDatabase`.
- Der Nutzer will den PC schlank halten: keine zusätzlichen Windows-Programme ohne Rückfrage; Docker Desktop hat keinen Autostart.
- Testdaten: `sail artisan migrate:fresh --seed` legt Fanclub `/nordtribuene` und Konten `plattform@`, `support@`, `admin@`, `kasse@` (Kassenwart), `mitglied@`, `vorstand@`, `vip@example.test` sowie das Nichtmitglied `gast@example.test` an; `neu@example.test` steht nur auf der Mitgliederliste (erster Login schaltet frei). Login-Codes stehen in `storage/logs/laravel.log`.
- Queued Mails (alle außer Login-Code) brauchen lokal `sail artisan queue:work`.

## Code-Konventionen (umgesetzt in Schritt 2)

- Bezeichner englisch, UI-Texte deutsch mit **du** (wie im Prototyp). Kürzel im Gespräch: FCA = Fanclub-Admin (in UI-Texten ausschreiben). Begriffe: Mitgliedschaft = `Membership` (status `pending/active/rejected/blocked`, role `member/admin`), Vorabberechtigung = `advance_access` (`none/board/vip`), Fanclub-Status `requested/active/suspended`.
- Mandantentrennung: Modelle mit `fanclub_id` nutzen das Trait `App\Tenancy\BelongsToFanclub`. Ohne Fanclub-Kontext (`App\Tenancy\CurrentFanclub`) werfen Abfragen `MissingFanclubContext` (fail closed). Mandantenübergreifend nur explizit über `Model::acrossFanclubs()` oder `CurrentFanclub::runAs()`. `ResolveFanclub` läuft vor `SubstituteBindings`, Route-Model-Binding ist daher automatisch mandantengetrennt.
- Fahrten (Schritt 3): `Trip` mit `TripCategory` (eigene Tabelle, Reihenfolge `position`; Vorgaben je Fanclub in `fanclubs.settings.default_trip_categories`, Standard in `config/trips.php`). Begriffe: `vorab_ab` = `advance_booking_from`, `vorab_limit` = `advance_limit`, `buchung_ab` = `booking_from`, `mitgliederphase_bis` = `members_only_until`, manuelle Freigabe = `opened_for_non_members_at`, Buchungsschluss = `booking_until` (Pflicht, spätestens Anstoß), Vergabemodus `quota`/`request`, `bus_mode` `bus_required`. Anstoßzeit optional („noch offen“). Beträge in Cent (`*_cents`), Anzeige über `App\Support\Money`. Die Buchungsphase wird nur berechnet (`Trip::phase()`), nie gespeichert. Jeder Termin ist entweder festes Datum oder „X Tage vor dem Spiel um HH:MM“ (`App\Support\TripSchedule`, Regeln in `trips.schedule`, Vorgaben in `fanclubs.settings.default_trip_schedule`); der berechnete Zeitpunkt steht immer in der Datumsspalte und wird beim Speichern mit neuem Spieldatum neu berechnet.
- Buchung (Schritt 4): `Order` (eine je Mitglied und Fahrt, Nummer `JJJJ-NNNN` je Fanclub) mit `OrderItem` (Ticket oder `bus_only`, Preis-Snapshot in Cent). Status in `OrderItemStatus`; Plätze belegen nur `holdingSeat()`-Status, Limits zählen `active()`. Alle platzverändernden Aktionen (Buchen, Zuteilen, Abgeben, Fahrt bearbeiten) laufen in `App\Support\BookingLock` (Sperre auf die Fanclub-Zeile). Regeln in `App\Actions\PlaceOrder`; Vorab-Tickets sind auch bei Wunschbuchung fest; Wünsche/Warteliste zieht das Mitglied sofort zurück, alles andere ist „Abgabe beantragt“ mit Admin-Bestätigung.
- Admin-Bestellübersicht (Schritt 5): Massenaktionen in `App\Actions\ProcessOrders` (gültig → Zahlungsaufforderung → bezahlt → zugewiesen, Abgabe bestätigen, Mail an Besteller), unpassende Bestellungen werden übersprungen. `PaymentRequest` je Versand (Verwendungszweck = Bestellnummer, bei Nachbuchung `-2`, `-3`), Positionen hängen über `payment_request_id` daran. Nachbuchen setzt die Prüfung zurück. Bankverbindung und Zahlungsfrist („X Tage vor dem Spiel“, Standard 3) in `fanclubs.settings` (`bank`, `payment_days_before_match`). Änderung der Bankverbindung: sofort `BankAccountChangedMail` (IBAN maskiert über `Iban::mask()`) an alle aktiven Admins inkl. des Ändernden sowie `fanclubs.contact_email` und die Rechtstexte-E-Mail; in Support-Sitzungen nur lesbar; bei nur einem Admin Hinweis auf einen zweiten. GiroCode über `App\Support\GiroCode` (EPC 002, UTF-8 ohne ECI; PNG in der Mail, SVG auf der Bestellseite). Mitgliederliste `MemberListEntry` (nur Namen), Abgleich `App\Support\MemberMatcher` (Treffer/ähnlich/kein Treffer), Import `App\Support\MemberListImport` (Excel-CSV inkl. Windows-1252). CSV-Exporte über `App\Support\Csv` (BOM, `;`, Formel-Schutz). Mail nur bei Zahlungseingang, nicht bei Zuweisung (die macht der Verein).
- Kassenwart (umgesetzt 05.12.2026): Flag `memberships.is_treasurer` neben der Rolle (in der Mitgliederverwaltung Kästchen „Admin“ und „Kassenwart“ nebeneinander; eigene Admin-Rolle nicht änderbar, eigenes Kassenwart-Kästchen schon). Admins haben es nicht automatisch. Bereich `/{slug}/kasse` (Middleware `fanclub.treasurer` + `two-factor`, `TreasuryController`): Fahrten mit offenen Zahlungsaufforderungen, Bankverbindung lesend, Euro-Symbol je Zahlungsaufforderung (`<x-payment-toggle>`, grau = offen, grün = bezahlt), Bestellung zeigt offen/teilweise/bezahlt (`Order::paymentState()`, `<x-payment-state>`). Logik in `App\Actions\RecordPayment` (unter `BookingLock`): bezahlt je Zahlungsaufforderung mit `PaymentReceivedMail` (Verwendungszweck statt Bestellnummer), Rücknahme bis zur Zuweisung (Audit `order.payment_reverted`). Massenaktion „Als bezahlt markieren“ und das klickbare Euro-Symbol in der Admin-Bestellübersicht nur für Kassenwarte (`OrderController::isTreasurer()`), sonst 403. Support-Sitzungen können Zahlungen nie vermerken. Kassenwart ohne Admin-Rolle kommt nicht in den Admin-Bereich.
- Plattform-Verwaltung: Detailseite je Fanclub (`/plattform/fanclubs/{slug}`) mit Admins, Nutzungszahlen je Spielmonat (`App\Support\FanclubUsage`, berechnet, nicht gespeichert), Tarif und Vertragsende. Tarif (umgesetzt 05.12.2026) = `fanclubs.plan` (`App\Enums\FanclubPlan`: `demo` „Demo (30 Tage)“, `basic` „Basis“, `premium` (erst mit Banking-Anbindung, `isAvailable()` false, im Formular deaktiviert), `free` „kostenfrei“) plus Größe `fanclubs.member_limit` (Auswahl `platform.plan_sizes` 200/500/2.000 oder individuell als Zahl; null = unbegrenzt). Die Größe ist die Obergrenze der Zugänge: gezählt werden aktive und wartende Mitgliedschaften inkl. Admins und Nichtmitglieder (`App\Support\MemberLimit`). Ist sie erreicht, werden neue Zugänge abgelehnt (Registrierung, Freischaltung über die Mitgliederliste, Zugangsanfrage, Wieder-Freigabe gesperrter/abgelehnter; Exception `MemberLimitReached`), bestehende bleiben unberührt; vom Plattform-Admin hinzugefügte Admins zählen, sind aber nie gesperrt. `MemberLimitMail` an aktive Fanclub-Admins und Plattform-Admins einmal bei 90 % und einmal bei 100 % (`settings.member_limit_notified`, zurückgesetzt unter 90 %). Neue und freigegebene Fanclubs starten mit `Fanclub::demoTariff()` (Demo, kleinste Größe, Vertragsende heute + 30 Tage); Wechsel auf Demo ohne Datum setzt ebenfalls + 30 Tage. Demo-Ende sperrt nicht automatisch: `app:check-demo-plans` (täglich 08:00) mailt `DemoEndingMail` an die Plattform-Admins 7 Tage vorher und bei Ablauf (je einmal, `settings.demo_notice`), gesperrt wird manuell. Der Fanclub-Admin sieht Tarif, Demo-Ende und Belegung im Admin-Dashboard. Ablehnen einer Zugangsanfrage mit Rückfrage und optionalem Absagegrund: `FanclubRequestRejectedMail` an die Kontaktperson, danach wird die Anfrage gelöscht (Audit `fanclub.request_rejected` mit Grund). Adresswechsel legt `FanclubSlugRedirect` an (301 auf die neue Adresse, alte Adresse bleibt für den Fanclub reserviert). Plattform-Admin kann Admins hinzufügen/entfernen (nie den letzten) und 2FA von Fanclub-Admins, Support-Benutzern und anderen Plattform-Admins zurücksetzen (nie die eigene; Notfall per Konsole). Fanclub löschen (Vertragsende, AVV § 6): nur gesperrte Fanclubs, Bestätigung durch Eintippen des Namens, `App\Actions\DeleteFanclub` löscht alle Fanclub-Daten (per FK-Kaskade) samt Änderungsprotokoll und Konten ohne weitere Mitgliedschaft (Plattform-Konten nie); Nachweis als Audit `platform.fanclub_deleted` ohne Fanclub-Bezug (Name, Slug, Anzahlen). Neue Tabellen mit `fanclub_id` brauchen einen Fremdschlüssel mit `cascadeOnDelete` (`FanclubDeletionTest` prüft alle Tabellen mit `fanclub_id`; neue Daten dort im Test mit anlegen).
- Zugang und Mitgliedschaft: `Membership` ist der Zugang zum Fanclub; ob jemand Mitglied des Fanclubs ist, steht in `memberships.is_club_member`. Nichtmitglied-Konten buchen erst ab der Freigabe für Nichtmitglieder (Phase 3), dann für beliebige Personen. Je Ticket bleibt „Mitglied ja/nein“ (Ticketinhaber), geprüft per Namensabgleich durch den Admin (fehlertolerant, keine harte Sperre beim Buchen, da zeitkritisch). Ein gemeinsames Kontingent für alle. Mitgliederliste mit optionaler E-Mail: gelistete Adressen werden beim Login ohne Freigabe als Mitglied freigeschaltet (`App\Actions\ActivateListedMembers`, gesperrte/abgelehnte bleiben); Begrüßungsmail einmalig je Adresse (`SendMemberWelcomeMails`, `welcomed_at`).
- Aufpreis Nichtmitglieder: `trips.non_member_surcharge_cents` (Vorgabe für neue Fahrten `fanclubs.settings.non_member_surcharge_cents`, Standard 5 €) je Ticket und Nur-Bus-Platz mit „Mitglied: nein“; `order_items.price_cents` enthält ihn, `surcharge_cents` ist der Anteil. Der Admin kann „Mitglied ja/nein“ einer Position korrigieren (Preis wird neu berechnet), nur solange keine Zahlungsaufforderung sie umfasst.
- Support-Zugang: Plattform-Admins legen Support-Benutzer an (`users.is_platform_support`, Seite `/plattform/support`; Plattform-Admins selbst nur per Konsole). Plattform-Admins und Support (`User::canProvideSupport()`) kommen in den Admin-Bereich eines Fanclubs nur über eine `SupportSession` mit Anlass, zeitlich begrenzt (`platform.support_session_minutes`, Standard 120), an Fanclub und Benutzer gebunden, eine aktive je Benutzer, endet auch beim Abmelden. Logik in `App\Support\SupportAccess`, Prüfung in `EnsureFanclubAdmin`. `Audit::log` setzt `support_session_id` automatisch; der Fanclub sieht Sitzungen im Admin-Dashboard und „Support“ im Änderungsprotokoll. Kein Anmelden als Mitglied; in der Sitzung zeigt die Mitgliederansicht (Start, Fahrtseiten) eine schreibgeschützte Vorschau als aktives Mitglied ohne Vorabberechtigung (`SupportAccess::previewMembership()`, nie gespeichert; `EnsureFanclubMember` lehnt alles außer GET ab). Keine Freigabe durch den Fanclub. Plattform-Konten (Admin, Support) sind Firmenadressen und nie Mitglied oder Fanclub-Admin; für Mitgliedschaften nutzen Mitarbeitende private Adressen. Erzwungen in `Membership::booted()` (Exception), dazu Fehlermeldungen beim Hinzufügen von Admins/Support, bei der Freischaltung und in `app:platform-admin`; `RequestMembership` ignoriert Plattform-Konten.
- Mails immer mit HTML- und Textteil: `Content(view: 'mail.html.x', text: 'mail.x')`, HTML auf `<x-mail.layout>` mit `<x-mail.button>`, `<x-mail.facts>`, `<x-mail.items>` (Inline-Styles, keine externen Bilder, alles escaped). Reine Textmails baut Brevo in HTML mit Tracking-Pixel um (Spam, sichtbarer Link); geprüft von `MailFormatTest`. Tracking in Brevo steht auf anonym; die Abschaltung hat der Brevo-Support am 07.12.2026 abgelehnt, Wechsel zu Scaleway TEM beschlossen (`docs/mail-anbieter-vergleich.md`).
- Rückfragen nie mit `confirm()` (Browser setzt den Dialog an den oberen Rand): Formular mit `data-confirm="Frage?"`, optional `data-confirm-ok="Knopftext"` und `data-confirm-danger` (roter Knopf); Dialog `<x-confirm-dialog>` im Layout, Logik in `resources/js/confirm-dialog.js` (mittig, auf dem Handy unten, Esc/Klick daneben bricht ab). Geprüft von `ConfirmDialogTest`.
- Queued Jobs und Mails bekommen nur einfache Werte, keine mandantengebundenen Modelle (Worker haben keinen Fanclub-Kontext).
- Admin-Aktionen mit `App\Support\Audit::log()` protokollieren.
- Admin-Bereiche: Middleware `auth`, `fanclub.admin` bzw. `platform.admin` und `two-factor` (TOTP einmal pro Sitzung).
- Security-Header global über `App\Http\Middleware\SecurityHeaders` (kein Einbetten in Frames, HSTS nur in Produktion); Seiten nie in iframes einbetten wollen, ohne die Middleware anzupassen.
- MariaDB: für Pflicht-Zeitstempel `dateTime` statt `timestamp` (sonst ggf. `ON UPDATE CURRENT_TIMESTAMP`).
- Migrationen nur erweiternd („expand, then contract“): neue Spalten/Tabellen anlegen und Code umstellen; Spalten erst in einem späteren Release umbenennen oder löschen. Der alte Code muss mit dem neuen Schema laufen. `deploy.sh` schaltet bei anstehenden Migrationen automatisch den Wartungsmodus (`errors/503`, ohne Assets) ein und nach dem Umschalten wieder aus; scheitert der Deploy, bleibt er an (dann Schema prüfen, `artisan up`). Nie während eines Buchungsstarts deployen.
- Löschfristen: `Prunable`-Modelle über `model:prune` (abgelehnte Registrierungen 30 Tage, unbearbeitete Fanclub-Anfragen 90 Tage (`Fanclub::REQUEST_RETENTION_DAYS`, Audit `fanclub.request_expired`), Login-Codes 90 Tage, Audit-Log 1 Jahr) und `app:apply-retention` (Ticketdaten N Monate nach dem Spiel anonymisieren über `App\Actions\AnonymizeTrip`, Fanclub-Einstellung `anonymize_after_months`, Standard 3; personenbezogene Details im Audit-Log nach 90 Tagen entfernen). Zeitplan in `routes/console.php`. Jede neue Audit-Aktion in `ApplyRetention::PERSONAL_AUDIT_PREFIXES` (mit Personendaten) oder `NON_PERSONAL_AUDIT_ACTIONS` einordnen, sonst schlägt `AuditRetentionCoverageTest` fehl; außerdem braucht jede Aktion einen deutschen Klartext in `AppSupportAuditLabels` (alle Protokoll-Ansichten nutzen ihn, ebenfalls per Test geprüft). IBANs im Audit-Log nur maskiert.
- Rechtstexte: `/impressum`, `/datenschutz`, `/{slug}/datenschutz` (Fanclub als Verantwortlicher aus `fanclubs.settings.legal`). Datenschutzerklärung ist ein Entwurf (`LEGAL_PRIVACY_DRAFT=true` zeigt Hinweis), Hoster und Mailversand per `.env` (`LEGAL_HOSTER`, `LEGAL_MAIL_PROVIDER`).
- Lasttest (umgesetzt 05.12.2026, noch nicht auf Staging ausgeführt): `app:loadtest-seed` (Fanclubs `lasttest-*`, Sitzungen als CSV unter `storage/app/private/loadtest/`), `app:loadtest-report` (Überbuchungsprüfung), `app:loadtest-cleanup`; alle drei verweigern `APP_ENV=production`. k6-Skripte und Bedienung unter `loadtest/` (`README.md`), Konzept in `docs/performance.md`. Lasttests gegen Staging nur nach Freigabe und nie in der Nähe eines Buchungsstarts.
- Erster Plattform-Admin auf dem Server: `php artisan app:platform-admin <email>`; verlorene Authenticator-App: `php artisan app:reset-two-factor <email>`.

## Server und Umgebungen

- Serverweite Regeln, DNS beim Hoster, Mailversand (Scaleway) und die Belegung aller Projekte auf dem vServer: Repo `server` (`~/code/server/SERVER.md`, github.com/Heiko-Grossmann/server). Bei Änderungen am Server (Abonnement, Benutzer, DB, Cronjob, Schlüssel) dort die Belegung mitpflegen.
- DNS von `fanclub-ticketing.de` und `fanclubs-ticketing.de` liegt beim Hoster (nicht in Plesk); neue Einträge per Support-Anfrage.

- vServer Linux 1 bei webspace-verkauf.de, AlmaLinux 9.9, Plesk Obsidian 18.0.82 (Web Host Edition), OpenVZ/Virtuozzo-Container, Standort Deutschland.
- Hostname/Plesk: `https://server.fanclub-ticketing.de:8443` (umgestellt 08.12.2026)
- Domainwechsel auf `fanclub-ticketing.de` (ohne s) läuft: Staging, Produktion und Servername umgestellt am 08.12.2026, Mail-Absender noch nicht; die alte Domain ist gekündigt (Stand und Schritte in `docs/offene-punkte.md`). Verzeichnisse auf dem Server behalten den alten Namen.
- Staging: `https://staging.fanclub-ticketing.de` (HTTP-Basic-Auth über Plesk, Benutzer `staging`; die alte Adresse `staging.fanclubs-ticketing.de` leitet per 301 weiter), Docroot `/var/www/vhosts/fanclubs-ticketing.de/staging.fanclubs-ticketing.de`
- Produktion (eingerichtet 30.11.2026, noch nicht live): `https://fanclub-ticketing.de`, bis zum Livegang HTTP-Basic-Auth über Plesk (Benutzer `vorab`; die alte Adresse `fanclubs-ticketing.de` leitet samt `www` per 301 weiter), Docroot `/var/www/vhosts/fanclubs-ticketing.de/httpdocs/current/public`, DB `fct_production` (Benutzer `fct_production`, nur localhost), Cron (Plesk) minütlich `…/httpdocs/current/artisan schedule:run`, Scaleway-API-Schlüssel „production“ (SMTP), Deploy-Schlüssel `github-actions-deploy-production`, bevorzugte Domain ohne `www`.
- Systembenutzer/Deploy: `fct` (SSH nur per Schlüssel, `/bin/bash`), Home `/var/www/vhosts/fanclubs-ticketing.de`
- Datenbank Staging: `fct_staging`, Benutzer `fct_staging`, nur localhost. Zugangsdaten nur in `.env` auf dem Server.
- Bei Laravel-Installation: Docroot auf `…/public` setzen (Laravel Toolkit in Plesk ist installiert) und danach den Passwortschutz für Staging neu setzen.
- Container-Besonderheiten: firewalld funktioniert nicht zuverlässig (deaktiviert), Fail2Ban mit iptables funktioniert, kein Docker auf dem Server. `initscripts` und `network-scripts` sind per `dnf versionlock` gesperrt und dürfen nicht entfernt werden.
- Offene Punkte und Wünsche gesammelt in `docs/offene-punkte.md` (neue Wünsche dort eintragen).
- Funktionsumfang je Rolle (Plattform-Admin, Support, FCA, Kassenwart, Mitglied, Vorstand/VIP, Nichtmitglied): `docs/funktionsumfang.md`, nur auf ausdrückliche Aufforderung des Nutzers aktualisieren, nicht automatisch bei neuen Funktionen.
- Zugänge, Login-URLs und Testkonten je Umgebung und Rolle: `docs/zugaenge-und-rollen.md` (bei neuen Rollen/URLs/Konten aktuell halten, keine Passwörter).
- Nie direkt auf dem Server entwickeln. Ablauf: lokal → Git → Staging → Produktion.
- Deployment Staging: GitHub Actions `deploy-staging.yml` nach grünem „Tests“-Lauf auf `main` (oder manuell, dann aktueller Stand von `main`; andere Branches schlagen fehl, Prüfung im Job `verify` von `deploy.yml`, gilt auch für Produktion). Build auf dem Runner (`composer --no-dev`, `npm run build`), Upload per rsync nach `releases/<zeit>-<sha>`, Aktivierung mit `deploy/deploy.sh` (shared `.env`/`storage` verlinken, DB-Dump nach `shared/backups` (5 behalten, `app:apply-retention` löscht sie nach 30 Tagen), `migrate --force`, `optimize`, Symlink `current` umstellen, `queue:restart`, 3 Releases behalten). Docroot `…/staging.fanclubs-ticketing.de/current/public`. PHP auf der Konsole: `/opt/plesk/php/8.4/bin/php`. Cron (Plesk) minütlich `schedule:run`; der Scheduler startet auf Staging/Produktion auch den Queue-Worker (`queue:work --stop-when-empty`). Vorlage für die Server-`.env`: `.env.staging.example`. Mail auf Staging seit 11.12.2026 per SMTP über Scaleway TEM (`smtp.tem.scaleway.com:587`, Benutzer = Projekt-ID, Passwort = Secret Key des IAM-API-Schlüssels „staging“ nur in der Server-`.env`, Umstellung per `~/bin/fct-mail-scaleway.sh staging|production`, Schlüssel laufen nach 1 Jahr ab), Wechsel nur per `.env`. Staging verschickt nur an `MAIL_ALLOWED_DOMAINS` (cuadrum.de, gmx.de, gmail.com; `App\Listeners\RestrictMailRecipients`).
- Build und Upload für beide Umgebungen im wiederverwendbaren Workflow `deploy.yml`. Produktion (im Aufbau, Plan und Checkliste: `docs/produktion.md`): `deploy-production.yml` nur manuell, deployt nur Commits auf `main` mit grünem „Tests“-Lauf, die schon erfolgreich auf Staging liefen, und nur mit Häkchen „Staging-Checkliste erledigt“ (Checkliste in `docs/produktion.md`; Produktion erst deployen, wenn der Nutzer die Checkliste bestätigt hat); Pfad `…/httpdocs/{releases,shared,current}`, DB `fct_production`, Vorlage `.env.production.example`, keine Einschränkung der Mail-Domains, kein Seeder.

## Mandanten und URLs

- Eine App, eine Datenbank, Fanclubs per Pfad: `fanclub-ticketing.de/{fanclub-slug}` (Admin: `/{slug}/admin`, Plattform-Admin: `/plattform`).
- Jede fanclubbezogene Tabelle hat `fanclub_id`; ein globaler Query-Scope erzwingt die Trennung. Jede neue Abfrage auf Mandantensicherheit prüfen, Tests dafür sind Pflicht.

## Rollen und Anmeldung

- Plattform-Admin, Support (Plattform-Ebene, nur über Support-Sitzungen in Fanclubs), Fanclub-Admin (mind. 2 empfohlen), Kassenwart (vermerkt Zahlungseingänge, auch Admins nur mit dieser Rolle, 2FA Pflicht), Mitglied. Zusätzlich je Mitgliedschaft `vorab_berechtigung`: keine / Vorstand / VIP.
- Login per E-Mail + 6-stelligem Einmalcode (10 Min. gültig, gehasht, max. 5 Versuche, Rate-Limit). Code-Mails begrenzt (`config/platform.php` `login_codes`, per `.env` änderbar): je Adresse 3 in 10 Min. und 10 am Tag, je IP 60/Std. (sichtbar); an unbekannte Adressen (kein Konto, nicht auf der Mitgliederliste des Fanclubs) zusätzlich 5/Std. je IP, 30/Std. je Fanclub, 100/Std. gesamt, darüber still keine Mail (gleiche Antwort, Warnung im Log). Mitglieder am Buchungsstart sind von diesen Obergrenzen nie betroffen. Der Code geht direkt im Seitenaufruf raus, mit eigenem Zeitlimit (`login_codes.mail_timeout`, 5 s je SMTP-Antwort, höchstens rund 10 s); bei Versandfehlern Code-Seite mit Hinweis statt Fehlerseite (auf der Plattform-Anmeldung ohne Hinweis). Sitzung „Gerät merken“ 30 Tage. Knopf „Menü“ in der Kopfzeile (`<x-account-menu>`: Name, E-Mail, Rollen im aktuellen Bereich über `App\Support\AccountRoles`, laufende Support-Sitzung; Einträge Über mich, Admin-Bereich/Kasse bzw. Plattform/Support-Sitzungen je nach Rolle, Hilfe, Support, Abmelden; Gäste sehen nur „Hilfe“). Hilfe: `/hilfe` und `/{slug}/hilfe` (öffentlich, `HelpController`, View `help.show`, Abschnitte Anmelden/Mitglieder/Nichtmitglieder/Kassenwarte/Fanclub-Admins, passende aufgeklappt; bei neuen Funktionen mitpflegen). Support-Formular: `/support` und `/{slug}/support` (nur angemeldet, `SupportRequestController`, 5/Std. je Konto), `SupportRequestMail` an `platform.support_email` (`SUPPORT_EMAIL`, leer = ausgeblendet; `support@fanclub-ticketing.de`, zugleich `Reply-To` aller Mails über `mail.reply_to`; Mails mit eigenem `Reply-To` müssen es per `using` ersetzen, Laravel hängt sonst an), Reply-To Absender, nichts gespeichert. Kontaktadresse der Plattform in Mails und Datenschutzerklärung ist `legal.contact_email` (`info@fanclub-ticketing.de`), im Impressum steht die Firmenadresse. Seite „Über mich“ (`/konto` und `/{slug}/konto`, `AccountController`): Zugänge mit Rollen in allen Fanclubs, 2FA-Status, aktive Sitzungen (Tabelle `sessions`, Gerät grob aus dem User-Agent über `App\Support\UserAgent`) und „Auf allen anderen Geräten abmelden“ (löscht die anderen Sitzungen und erneuert `remember_token`, damit gemerkte Geräte einen neuen Code brauchen; dieses Gerät bleibt angemeldet). Admins zusätzlich TOTP (2FA): höchstens 5 Fehlversuche pro Minute und 20 pro Stunde je Benutzer, ab dem 10. Fehlversuch in einer Stunde Warn-Mail `TwoFactorFailuresMail` (höchstens einmal pro Stunde).
- Ein Konto je E-Mail, Mitgliedschaft je Fanclub mit Status (wartet / aktiv / abgelehnt / gesperrt).
- Fanclubs fragen Zugang beim Plattform-Admin an; Mitglieder registrieren sich und werden vom Fanclub-Admin freigegeben.

## Fahrten (Spieltage)

Felder: Gegner, Datum, Anstoß, Heim/Auswärts, Treffpunkt/Abfahrt, Status, Vergabemodus, Kategorien (Sitz/Steh/Ermäßigt mit Anzahl und Ticketpreis), Busplätze gesamt, Buspreis, Termine (siehe unten).

- **Bus:** Jedes Ticket wird immer mit Busplatz verkauft (Gesamtpreis = Ticketpreis + Buspreis). Freie Busplätze = Busplätze − Ticketkontingent; diese sind einzeln als „Nur Bus“ buchbar (meist 5–10). Feld `bus_modus` (nur_mit_bus/optional/ohne_bus) ist vorgesehen, vorerst fest `nur_mit_bus`.
- **Vergabemodus** (ein Auswahlfeld, gespeichert als `allocation_mode` + `waitlist_enabled`, Abbildung in `AllocationMode::options()`): „Festes Kontingent“ (`quota`, wer zuerst bestellt; Überbuchung per DB-Lock verhindern), „Festes Kontingent mit Warteliste“ (`quota` + Warteliste) oder „Ohne Kontingent“ (`request`, manuelle Vergabe z. B. nach Bestelleingang; Admin teilt zu/lehnt ab/Warteliste; empfohlen für Top-Spiele, Info-Icon `<x-info-tip>`). Mitglieder-Texte: Kontingent = „vorgemerkt, mit der Zahlungsaufforderung bestätigt“, Warteliste zusätzlich genannt, ohne Kontingent = „Ticketanfrage notiert, Zu- oder Absage folgt“. Bei Warteliste wählt der Besteller ab 2 Tickets „alle zusammen auf die Warteliste“ (Standard, `order_items.waitlist_group`, im Admin „nur zusammen (n)“) oder „freie vormerken, Rest Warteliste“. Nachrücken automatisch (`App\Actions\PromoteWaitlist`, unter `BookingLock`) bei bestätigter Abgabe, mehr Kontingent und vor jeder Neubuchung: älteste zuerst, Gruppen nur vollständig, passt eine Gruppe nicht, rückt der Nächste nach (Überspringen); nachgerückte Tickets werden „vorgemerkt“, Mail `WaitlistPromotedMail`, Audit `order.waitlist_promoted`. Im Admin teilt „Nachrücken“ eine wartende Gruppe nur ganz zu („Gruppe nachrücken (n)“); „Gruppe auflösen“ (nach Rücksprache, Audit `order_item.group_dissolved`) erlaubt Einzelzuteilung. Nur bei festem Kontingent mit Warteliste; abschalten lässt sich die Warteliste nur, wenn niemand mehr darauf steht. Massenaktion „Absage senden“ setzt offene Anfragen und Warteliste auf abgelehnt und mailt je Bestellung (Text änderbar, Audit `order.declined`).
- **Ermäßigt:** ohne Angabe eines Grundes; Nachweis bei Ticketausgabe. Keine Gesundheitsdaten speichern.
- Fahrten erscheinen für Mitglieder bis zum Spieltag und verschwinden am Tag danach.

## Dreistufige Buchung

1. **Vorabbuchung** ab `vorab_ab`: nur Vorstände/VIPs, bis `vorab_limit` Tickets je Person (Standard 1 = nur eigenes Ticket, je Fahrt einstellbar), nur Mitglieder-Tickets.
2. **Mitgliederphase** ab `buchung_ab`: alle freigegebenen Mitglieder, nur Tickets für Mitglieder.
3. **Freigabe für Nichtmitglieder** ab `mitgliederphase_bis` oder per manuellem Umschalten durch den Admin: Restplätze auch für Nichtmitglieder (gebucht weiterhin nur von angemeldeten Mitgliedern).

- Startzeiten serverseitig prüfen (nicht nur Button deaktivieren); vorher Countdown anzeigen.
- Max. 10 Tickets je Mitglied und Fahrt (Mitglieder- und Nichtmitglieder-Tickets zusammen); max. 10 Nur-Bus-Plätze. Mehr nur über den Admin.

## Bestellung und Ticket-Lebenszyklus

- Je Ticket: Vorname, Nachname, Kategorie, E-Mail für das digitale Ticket, Mitglied ja/nein. Je Nur-Bus-Platz: Vorname, Nachname.
- Kontakt für Rückfragen (E-Mail und/oder Telefon) optional am Ende; Bestätigung und Zahlungsaufforderung gehen an die Login-E-Mail.
- Nach dem Absenden ist die Bestellung schreibgeschützt. Erlaubt: Tickets nachbuchen; E-Mail-Adressen ändern bis zur finalen Zuweisung (protokolliert, für Admin markiert).
- **Keine Stornierung.** Stattdessen „Gebuchte Tickets wieder abgeben“: Mitglied beantragt, Admin bestätigt; Erstattung regelt der Admin außerhalb der Plattform.
- Status: vorgemerkt (`booked`) / Anfrage notiert (`requested`) → (Admin prüft, Bestellung „gültig“) → zahlung_offen → bezahlt → zugewiesen; daneben zugeteilt, abgelehnt, warteliste, abgabe_beantragt, abgegeben.
- **Mitgliederprüfung:** einmaliger Import einer Liste (nur Vorname, Nachname), danach im Admin pflegbar; automatischer Abgleich (Treffer/ähnlich/kein Treffer); Admin markiert Bestellung als gültig, ohne Liste rein manuell. Nur gültige Bestellungen erhalten eine Zahlungsaufforderung.

## Zahlungen

- Geld fließt immer direkt auf das Konto des Fanclubs, nie über die Plattform (ZAG).
- MVP: Admin sendet Zahlungsaufforderung (Betrag, Frist, Verwendungszweck = Bestellnummer, EPC-QR-Code/GiroCode); Kassenwart vermerkt „bezahlt“ je Zahlungsaufforderung, Admin markiert „zugewiesen“.
- Phase 3: Kontoauszug-Import (CSV/camt.053) mit automatischem Abgleich. Später optional FinTS oder PSD2-Dienst.
- Idee (offen): Umsätze zeitnah per FinTS abrufen (z. B. Hibiscus Payment-Server auf eigenem Banking-vServer) statt auf Kontoauszüge zu warten; vorher klären, ob das ein registrierungspflichtiger Kontoinformationsdienst (ZAG) ist. Details: `docs/idee-bankabruf.md`.
- Idee (offen; Support-Zugang umgesetzt): 30 Tage Testphase mit anschließendem Abo, Abo-Stufen (Standard: manuell/Umsatz-Import, Rolle Kassierer; Premium: automatischer Abgleich über finAPI/Tink), Abrechnung der Abos. Details: `docs/idee-abo-und-support.md`.

## Admin-Bereich

- Fahrt anlegen/bearbeiten inkl. aller Termine, Kontingente, Preise, Vergabemodus.
- Übersicht je Fahrt: Belegung je Kategorie und Bus, Bestellungen mit Filter/Suche, Massenaktionen (gültig markieren, Zahlungsaufforderung, bezahlt, zugewiesen, Abgabe bestätigen, Mail an Besteller), Export für den Verein (Vorname;Nachname;E-Mail;Kategorie) und Busliste, Änderungsprotokoll.
- Mitglieder: Registrierungen freigeben, Vorstand/VIP setzen, Mitgliederliste importieren.

## Datenschutz (Pflicht in jedem Feature)

- Plattform = Auftragsverarbeiter, Fanclub = Verantwortlicher. AVV mit Fanclubs und Hoster.
- Datenminimierung: keine Geburtsdaten, Adressen, Ermäßigungsgründe oder Gesundheitsdaten.
- Löschkonzept: Ticketdaten 3 Monate nach dem Spiel anonymisieren (einstellbar), abgelehnte Registrierungen nach 30 Tagen, unbearbeitete Fanclub-Anfragen nach 90 Tagen, Login-Codes nach 90 Tagen, Audit-Log 1 Jahr (personenbezogene Details nach 90 Tagen entfernt), technische Logs 14 Tage (umgesetzt in Schritt 6), Deploy-Dumps 30 Tage.
- Nur technisch notwendige Cookies, Schriften lokal einbinden, keine externen Tracker.
- Admin-Aktionen ins Audit-Log.

## Abrechnung (später)

Tarif je Fanclub, Vertragsende, Status aktiv/gesperrt und Nutzungszähler von Anfang an im Datenmodell. Rechnungsstellung zunächst manuell.

## Reihenfolge der Umsetzung (MVP, Phase 1)

1. Laravel-Projekt mit Sail, Git-Repo, CI mit Tests
2. Mandanten, Rollen, Login per E-Mail-Code, Registrierung mit Freigabe
3. Fahrten mit Terminen, Kontingenten, Bus, beiden Vergabemodi
4. Buchung (dreistufig), Bestellung schreibgeschützt, Nachbuchen, E-Mail ändern, Abgabe
5. Admin-Übersicht, Mitgliederprüfung, Zahlungsaufforderung mit GiroCode, Exporte
6. Rechtstexte (Impressum, Datenschutz), Löschjobs, Deployment auf Staging

## Farbschemata je Fanclub (umgesetzt)

- 10 vordefinierte Schemata in `config/branding.php` (angelehnt an Vereinsfarben der Bundesliga 2026/27, nur nach Farben benannt, nie nach Vereinen), Standard Rot-Weiß. Fanclub speichert nur den Schlüssel in `fanclubs.branding.color_scheme` (keine freien Farben), Zugriff über `App\Support\ColorSchemes`.
- Je Schema `primary` (Kopf, weiße Schrift), `accent` mit `on_accent` (Schrift darauf) und `accent_ink` (Akzent als Text/Outline auf Weiß). CSS: `bg-brand`, `bg-accent text-on-accent`, `text-accent-ink`; nie `text-accent` auf Weiß. WCAG AA für jedes Schema per Test (`tests/Feature/ColorSchemeTest.php`).
- Auswahl per Auswahlliste mit Live-Vorschau (`<x-color-scheme-picker>`) durch Plattform-Admin (Fanclub bearbeiten) und Fanclub-Admin (Einstellungen → Darstellung), protokolliert.
- Logo (umgesetzt 05.12.2026): `App\Support\FanclubLogo`. Nur PNG/JPG bis 1 MB, nie SVG; wird mit GD neu kodiert (entfernt Metadaten und Eingeschleustes), auf höchstens 256 px verkleinert und als PNG auf der privaten Disk `local` unter `logos/{fanclub_id}/{version}.png` gespeichert (auf dem Server in `shared/storage`, überlebt Releases). `fanclubs.branding.logo` enthält nur die Version (12 Hex-Zeichen, Hash), die auch in der URL steht (`/{slug}/logo/{version}.png`, öffentlich, ein Jahr Cache). Anzeige klein in der Kopfzeile (`layouts/app`) und groß auf Anmeldung/Code/Registrierung (`<x-fanclub-logo-hero>`); Upload über `<x-logo-upload>` + `<x-logo-upload-forms>` (eigene Formulare außerhalb des Einstellungsformulars) mit Pflicht-Häkchen zu den Rechten, Audit `settings.logo_*` bzw. `fanclub.logo_*`. `DeleteFanclub` löscht die Dateien. Nicht in Mails (später, nur eingebettet).

## Nicht tun

- Keine Stornierungsfunktion für Mitglieder.
- Keine Zahlungen über ein Konto der Plattform.
- Keine Vereinsmarken (Logo, Name als Produktname, Kürzel wie „FCB“) im Produkt oder in Domains; `fcb-fanclubs-ticketing.de` ist gekündigt und wird nicht genutzt.
- Keine Pakete auf dem Server entfernen, ohne die Abhängigkeiten zu prüfen (Plesk-Installer hat schon einmal versucht, Plesk selbst zu entfernen).
