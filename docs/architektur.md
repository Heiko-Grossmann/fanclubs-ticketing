# Architektur

Stand: 15.12.2026. Überblick über Nutzer, Komponenten und Infrastruktur der Plattform. Details zu Entscheidungen stehen in `CLAUDE.md`, zum Server in `~/code/server/SERVER.md`, zur Produktion in `docs/produktion.md`. Keine Passwörter oder Schlüssel in diese Datei schreiben.

Die Diagramme sind Mermaid und werden auf GitHub direkt angezeigt.

## 1. Kontext: Wer nutzt die Plattform, welche Dienste hängen daran?

```mermaid
flowchart LR
    M["Mitglied / Nichtmitglied<br/>Browser, mobil"]
    FA["Fanclub-Admin<br/>Browser + Authenticator-App"]
    KW["Kassenwart<br/>Browser + Authenticator-App"]
    PA["Plattform-Admin (CUADRUM)<br/>Browser + Authenticator-App"]
    SU["Support (CUADRUM)<br/>Firmenkonto + Authenticator-App"]
    I["Interessent<br/>neuer Fanclub"]

    P(["Fanclub-Ticketing<br/>fanclub-ticketing.de"])

    B["Scaleway TEM (Paris)<br/>Mailversand per SMTP"]
    MS["Microsoft 365 (CUADRUM)<br/>Postfächer support@ und info@"]
    BANK["Bank des Fanclubs<br/>Überweisung per GiroCode"]
    GH["GitHub<br/>Code, CI, Deploy"]
    V["Verein / Ticketstelle<br/>erhält CSV-Export"]

    M -- "Anmelden per Mail-Code, buchen, Tickets abgeben" --> P
    FA -- "Fahrten, Bestellungen, Mitglieder,<br/>Zahlungsaufforderungen" --> P
    KW -- "Zahlungseingänge je<br/>Zahlungsaufforderung vermerken" --> P
    PA -- "Fanclubs freischalten, verwalten, löschen,<br/>Support-Team, Support-Sitzungen" --> P
    SU -- "Support-Sitzung: Admin-Bereich eines<br/>Fanclubs, befristet, protokolliert" --> P
    I -- "Fanclub anfragen" --> P
    P -- "Login-Codes, Bestätigungen, Zahlungsaufforderungen,<br/>Absagen, Nachrücken, Bankänderung" --> B
    B -- "Mails" --> M
    B -- "Mails" --> FA
    B -- "Anfragen aus dem Support-Formular" --> MS
    M -. "Antworten auf Mails der Plattform" .-> MS
    MS -. "Antwort aus dem Postfach" .-> M
    M -. "überweist direkt, nie über die Plattform" .-> BANK
    KW -. "prüft Zahlungseingang, vermerkt bezahlt" .-> BANK
    FA -. "Export Vorname;Nachname;E-Mail;Kategorie" .-> V
    GH -- "Deploy per SSH/rsync" --> P
```

Rollen nach DSGVO: Der **Fanclub** ist Verantwortlicher für die Daten seiner Mitglieder und Bestellungen, **CUADRUM** ist Auftragsverarbeiter, **webspace-verkauf.de** (Hosting) und **Scaleway** (Mailversand) sind Unterauftragsverarbeiter. Microsoft 365 der CUADRUM empfängt Anfragen aus dem Support-Formular (`support@`, Versand über Scaleway, `Reply-To` ist der Absender; in der Plattform wird nichts gespeichert), Antworten auf Mails der Plattform (`Reply-To: support@`) und Mails an `info@`. Dabei können Personendaten von Mitgliedern anfallen; Microsoft steht deshalb im Entwurf von Datenschutzerklärung und AVV (Anlage 3), samt möglicher Übermittlung in Drittländer. GitHub enthält nur Code, keine Personendaten.

Der Mailversand läuft seit 11.12.2026 über Scaleway Transactional Email statt Brevo (Brevo erzwang Link- und Öffnungs-Tracking, Details in `docs/mail-anbieter-vergleich.md`). Absender `noreply@fanclub-ticketing.de`, SPF/DKIM/DMARC beim Hoster.

Kassenwart ist eine Rolle je Mitgliedschaft (`memberships.is_treasurer`) neben Admin/Mitglied. Nur Kassenwarte vermerken Zahlungseingänge, auch Admins nur mit dieser Rolle; Support-Sitzungen nie.

Konten des Plattform-Teams (Plattform-Admin, Support) sind Firmenkonten und nie Mitglied oder Admin eines Fanclubs. In den Admin-Bereich eines Fanclubs kommen sie nur über eine Support-Sitzung (siehe Abschnitt 2).

## 2. Komponenten der Anwendung

Eine Laravel-13-Anwendung (PHP 8.4) mit einer Datenbank für alle Fanclubs. Fanclubs werden über den Pfad getrennt (`/{slug}`), jede fanclubbezogene Tabelle hat `fanclub_id`.

```mermaid
flowchart TB
    subgraph Web["Web (Blade, Alpine.js, Tailwind 4)"]
        PUB["Öffentlich<br/>Start, Fanclub anfragen,<br/>Impressum, Datenschutz"]
        AUTH["Anmeldung<br/>Mail-Code, Gerät merken,<br/>2FA (TOTP) für Admins und Kassenwarte,<br/>Mein Konto (Rollen, Geräte)"]
        MEM["Mitgliederbereich /{slug}<br/>Fahrten, Buchen, Bestellungen"]
        ADM["Fanclub-Admin /{slug}/admin<br/>Fahrten, Bestellungen, Mitglieder,<br/>Einstellungen, Exporte"]
        KAS["Kasse /{slug}/kasse<br/>Zahlungsaufforderungen, bezahlt/Rücknahme,<br/>Bankverbindung lesend"]
        PLT["Plattform /plattform<br/>Fanclubs, Anfragen, Nutzung, Löschen"]
        SPT["Support /plattform/support<br/>Support-Team, Sitzungen starten/beenden"]
    end

    subgraph MW["Middleware"]
        RF["ResolveFanclub<br/>setzt CurrentFanclub"]
        GUARD["auth, fanclub.admin, fanclub.treasurer,<br/>platform.admin, platform.support,<br/>two-factor"]
        SA["SupportAccess<br/>aktive Support-Sitzung<br/>(Plattform-Team im Fanclub-Admin)"]
    end

    subgraph Domain["Fachlogik"]
        ACT["Actions<br/>PlaceOrder, ProcessOrders, RecordPayment,<br/>PromoteWaitlist, SaveTrip, RequestMembership,<br/>ActivateListedMembers, AnonymizeTrip, DeleteFanclub"]
        SUP["Support<br/>BookingLock, TripSchedule, TripOccupancy,<br/>MemberMatcher, MemberLimit, GiroCode, Csv,<br/>Money, ColorSchemes, Audit"]
        TEN["Mandantentrennung<br/>BelongsToFanclub + FanclubScope<br/>(ohne Kontext: Fehler)"]
    end

    subgraph Async["Hintergrund"]
        Q["Datenbank-Queue<br/>Mails außer Login-Code"]
        SCH["Scheduler (minütlich per Cron)<br/>queue:work, model:prune,<br/>app:apply-retention, queue:prune-failed,<br/>app:check-demo-plans (täglich)"]
    end

    DB[("MariaDB 11.8<br/>eine DB je Umgebung")]
    MAIL["Mailer SMTP → Scaleway TEM"]

    PUB --> RF
    AUTH --> RF
    MEM --> RF --> GUARD --> ACT
    ADM --> RF
    KAS --> RF
    PLT --> GUARD
    SPT --> GUARD
    GUARD -- "fanclub.admin für Plattform-Team" --> SA
    SA -- "support_session_id im Audit-Log" --> SUP
    ACT --> SUP
    ACT --> TEN --> DB
    SUP --> DB
    ACT -- "Login-Code sofort" --> MAIL
    ACT -- "übrige Mails" --> Q --> MAIL
    SCH --> Q
    SCH --> DB
```

### Datenmodell (vereinfacht)

```mermaid
erDiagram
    FANCLUB ||--o{ MEMBERSHIP : hat
    USER ||--o{ MEMBERSHIP : hat
    FANCLUB ||--o{ MEMBER_LIST_ENTRY : "Mitgliederliste"
    FANCLUB ||--o{ TRIP : bietet
    TRIP ||--o{ TRIP_CATEGORY : "Kategorien"
    TRIP ||--o{ ORDER : erhält
    USER ||--o{ ORDER : bestellt
    ORDER ||--o{ ORDER_ITEM : enthält
    ORDER ||--o{ PAYMENT_REQUEST : "Zahlungsaufforderungen"
    PAYMENT_REQUEST ||--o{ ORDER_ITEM : umfasst
    FANCLUB ||--o{ AUDIT_LOG : protokolliert
    FANCLUB ||--o{ SUPPORT_SESSION : "Support-Zugriffe"
    USER ||--o{ SUPPORT_SESSION : "Plattform-Team"
    SUPPORT_SESSION ||--o{ AUDIT_LOG : kennzeichnet
    FANCLUB ||--o{ FANCLUB_SLUG_REDIRECT : "alte Adressen"
    USER ||--o{ LOGIN_CODE : "Einmalcodes"
```

- Beträge in Cent, Preise als Snapshot in `order_items`.
- Vergabemodus: festes Kontingent, festes Kontingent mit Warteliste oder ohne Kontingent (Vergabe durch den Admin), gespeichert als `trips.allocation_mode` + `waitlist_enabled`. Wünscht der Besteller seine Tickets „nur zusammen“, kommen bei zu wenig freien Plätzen alle auf die Warteliste und tragen dieselbe `order_items.waitlist_group`.
- Nachrücken von der Warteliste (`PromoteWaitlist`, nur festes Kontingent mit Warteliste, immer unter `BookingLock`): bei bestätigter Abgabe, mehr Kontingent beim Bearbeiten der Fahrt und vor jeder Neubuchung. Älteste Tickets zuerst, Gruppen nur vollständig; passt eine Gruppe nicht, rückt der Nächste nach. Nachgerückte Tickets sind „vorgemerkt“, der Besteller bekommt eine Mail (`WaitlistPromotedMail`).
- Buchungsphase wird nur berechnet (`Trip::phase()`), nie gespeichert. Mitglieder ohne Vorabberechtigung sehen die Vorabphase nicht (`BookingPhase::shownTo()`: Status bleibt „Angekündigt“, kein Vorab-Schritt, volles Kontingent als frei bis zur Mitgliederphase).
- Platzverändernde Aktionen laufen unter einer Sperre auf die Fanclub-Zeile (`BookingLock`), damit nichts überbucht wird. Plätze werden erst beim Absenden belegt; das offene Buchungsformular lädt die freien Plätze alle 15 Sekunden nach (`GET /{slug}/fahrten/{trip}/plaetze`, nur Anzeige, keine Reservierung).
- `users.is_platform_admin` / `is_platform_support` kennzeichnen das Plattform-Team; diese Konten haben nie eine `MEMBERSHIP` (im Modell erzwungen).
- `SUPPORT_SESSION` (wie `AUDIT_LOG` ohne Mandanten-Scope, immer nach `fanclub_id` filtern): Anlass, Start, Ablauf (Standard 120 Minuten), Ende; 1 Jahr aufbewahrt.
- `MEMBERSHIP`: `role` (member/admin) und unabhängig davon `is_treasurer` (Kassenwart).
- Tarif je Fanclub: `fanclubs.plan` (`FanclubPlan`: demo/basic/premium/free, Premium erst mit Banking-Anbindung) und `fanclubs.member_limit` (Obergrenze der Zugänge, null = unbegrenzt), dazu `contract_ends_at`. `MemberLimit` zählt aktive und wartende `MEMBERSHIP`s; ist die Grenze erreicht, legen Registrierung, Freischaltung über die Mitgliederliste und Zugangsanfrage keine neue Mitgliedschaft an (Prüfung in derselben Transaktion, Ausnahme `MemberLimitReached`), bestehende bleiben. Hinweis-Mails bei 90 %/100 % an Fanclub- und Plattform-Admins (`MemberLimitMail`) und vor/bei Demo-Ende an die Plattform-Admins (`DemoEndingMail`, Job `app:check-demo-plans`); welche schon versendet sind, steht in `fanclubs.settings`. Keine automatische Sperre.
- Zahlungseingang wird je `PAYMENT_REQUEST` vermerkt (`paid_at`, `RecordPayment` unter `BookingLock`): dessen Positionen gehen von „Zahlung offen“ auf „bezahlt“. Rücknahme nur, solange keine Position zugewiesen ist. Der Zahlstatus der Bestellung (offen/teilweise/bezahlt) wird berechnet, nicht gespeichert.
- Fanclub löschen (Vertragsende): alle Tabellen mit `fanclub_id` hängen per Fremdschlüssel mit `ON DELETE CASCADE` am Fanclub; `DeleteFanclub` löscht zusätzlich das Änderungsprotokoll des Fanclubs sowie Konten ohne weitere Mitgliedschaft samt deren Login-Codes und Sitzungen (Plattform-Konten nie). `FanclubDeletionTest` prüft jede Tabelle mit `fanclub_id`.
- Dateien außerhalb der Datenbank: bisher nur das Fanclub-Logo (`FanclubLogo`). Es liegt als PNG auf der privaten Disk `local` unter `logos/{fanclub_id}/{version}.png` (Server: `shared/storage/app/private`, bleibt bei jedem Release erhalten); in `fanclubs.branding.logo` steht nur die Version (Hash). Fremdschlüssel greifen hier nicht, daher löscht `DeleteFanclub` die Dateien nach dem Commit selbst. Neue Uploads ebenso unter einem Pfad mit `fanclub_id` ablegen und beim Löschen mitnehmen.

### Ablauf: Fanclub löschen

```mermaid
sequenceDiagram
    actor PA as Plattform-Admin
    participant App as Plattform
    participant DB as MariaDB

    PA->>App: Fanclub sperren (Vertragsende)
    PA->>App: Gefahrenzone: Namen eintippen, endgültig löschen
    App->>App: nur gesperrte Fanclubs, Name muss passen
    App->>DB: Transaktion: Audit-Log des Fanclubs löschen
    App->>DB: Fanclub löschen (Kaskade über alle Tabellen mit fanclub_id, inkl. Support-Sitzungen)
    App->>DB: Konten ohne weitere Mitgliedschaft löschen (Plattform-Konten nie)
    App->>DB: Audit "platform.fanclub_deleted" ohne Fanclub-Bezug (Name, Slug, Anzahlen)
```

Daten in Sicherungen (Plesk, Deploy-Dumps, Hoster) verschwinden erst mit deren Ablauf; das steht so in AVV/TOM.

### Ablauf: Support-Sitzung

```mermaid
sequenceDiagram
    actor S as Support / Plattform-Admin
    participant App as Plattform
    participant DB as MariaDB
    actor FA as Fanclub-Admin

    S->>App: /plattform/anmelden (Mail-Code + 2FA)
    S->>App: Sitzung starten (Fanclub, Anlass)
    App->>DB: support_sessions anlegen, laufende eigene Sitzung beenden
    App->>DB: Audit "support.session_started"
    S->>App: /{slug}/admin (Hinweisbalken)
    App->>App: EnsureFanclubAdmin prüft Sitzung (Benutzer, Fanclub, nicht abgelaufen)
    S->>App: Admin-Aktion
    App->>DB: Audit-Eintrag mit support_session_id
    S->>App: /{slug} Mitgliederansicht (nur Vorschau inkl. Entwürfe, POST abgelehnt)
    S->>App: Beenden / Abmelden / Ablauf
    App->>DB: ended_at, Audit "support.session_ended"
    FA->>App: Dashboard "Support-Zugriffe", Protokoll mit Kennzeichen "Support"
```

### Ablauf: Buchung bis Zuweisung

```mermaid
sequenceDiagram
    actor Mitglied
    participant App as Plattform
    participant DB as MariaDB
    participant TEM as Scaleway TEM
    actor Admin as Fanclub-Admin
    actor KW as Kassenwart
    participant Bank as Bank des Fanclubs

    Mitglied->>App: Anmelden (E-Mail)
    App->>TEM: Login-Code (sofort)
    TEM-->>Mitglied: Mail mit Code
    Mitglied->>App: Code eingeben, Fahrt öffnen
    loop alle 15 s, solange das Formular offen ist
        Mitglied->>App: freie Plätze abfragen (nur Anzeige)
        App->>DB: TripOccupancy lesen
    end
    Mitglied->>App: Buchung absenden
    App->>DB: BookingLock, Regeln prüfen (Phase, Limits, Kontingent), Bestellung speichern
    App->>TEM: Bestellbestätigung (Queue): vorgemerkt / Warteliste / Anfrage notiert
    opt Warteliste: Abgabe bestätigt oder Kontingent erhöht
        App->>DB: PromoteWaitlist (älteste zuerst, Gruppen vollständig)
        App->>TEM: "Du bist nachgerückt" (Queue)
    end
    opt Ohne Kontingent oder Warteliste
        Admin->>App: zuteilen oder "Absage senden"
        App->>TEM: Absage an Besteller ohne Zuteilung (Queue)
    end
    Admin->>App: Bestellung prüfen (Mitgliederliste), "gültig"
    Admin->>App: Zahlungsaufforderung senden
    App->>TEM: Zahlungsaufforderung mit GiroCode (Queue)
    Mitglied->>Bank: Überweisung (Verwendungszweck = Bestellnummer, bei Nachbuchung -2, -3)
    KW->>Bank: Zahlungseingang prüfen
    KW->>App: Euro-Symbol je Zahlungsaufforderung: "bezahlt" (Rücknahme bis zur Zuweisung)
    App->>TEM: Zahlungseingang bestätigt (Queue)
    Admin->>App: "zugewiesen"
```

## 3. Infrastruktur und Betrieb

```mermaid
flowchart TB
    DEV["Entwickler-PC<br/>Windows 11 + WSL2 + Docker<br/>Laravel Sail (App, MariaDB 11.8)"]

    subgraph GitHub
        REPO["Privates Repo<br/>fanclubs-ticketing"]
        CI["Actions: Tests<br/>Pest gegen MariaDB 11.8"]
        DS["Actions: Deploy staging<br/>automatisch nach grünen Tests"]
        DP["Actions: Deploy production<br/>nur manuell, nur grüne Commits"]
    end

    subgraph Hoster["webspace-verkauf.de (Deutschland)"]
        DNS["DNS fanclub-ticketing.de: Website, Servername<br/>fanclubs-ticketing.de: Mail-Absender<br/>(SPF, DKIM, DMARC)"]
        SNAP["Server-Sicherung täglich<br/>+ Snapshots"]
        subgraph VS["vServer: AlmaLinux 9, Plesk Obsidian, OpenVZ-Container"]
            NGX["nginx + Apache<br/>Let's Encrypt, HTTP-Passwort bis Livegang"]
            FPM["PHP-FPM 8.4<br/>Systembenutzer fct"]
            subgraph STG["Staging"]
                S_APP["staging.fanclub-ticketing.de<br/>releases/ current/ shared/"]
                S_DB[("fct_staging")]
            end
            subgraph PRD["Produktion"]
                P_APP["fanclub-ticketing.de<br/>releases/ current/ shared/"]
                P_DB[("fct_production")]
            end
            CRON["Plesk-Cron minütlich<br/>schedule:run je Umgebung"]
            MDB["MariaDB 11.8 LTS<br/>nur localhost"]
            PBK["Plesk-Sicherung täglich<br/>/var/lib/psa/dumps"]
            DUMPS["DB-Dump vor jeder Migration<br/>shared/backups (5, max. 30 Tage)"]
        end
    end

    MAILSVC["Scaleway TEM (Paris)<br/>SMTP smtp.tem.scaleway.com:587<br/>IAM-Schlüssel je Umgebung, nur Versandrecht"]
    USERS["Nutzer"]

    DEV -- "git push" --> REPO --> CI --> DS
    CI -. "grün" .-> DP
    DS -- "rsync + deploy.sh per SSH-Schlüssel" --> S_APP
    DP -- "rsync + deploy.sh per SSH-Schlüssel" --> P_APP
    USERS -- "HTTPS" --> NGX --> FPM
    FPM --> S_APP
    FPM --> P_APP
    S_APP --> S_DB
    P_APP --> P_DB
    S_DB --- MDB
    P_DB --- MDB
    CRON --> S_APP
    CRON --> P_APP
    S_APP -- "SMTP" --> MAILSVC
    P_APP -- "SMTP" --> MAILSVC
    DNS -.-> NGX
    DNS -.-> MAILSVC
```

### Umgebungen

| | Lokal | Staging | Produktion |
| --- | --- | --- | --- |
| Adresse | `localhost:8000` | `staging.fanclub-ticketing.de` | `fanclub-ticketing.de` |
| Schutz | – | HTTP-Passwort | HTTP-Passwort bis Livegang |
| Deploy | – | automatisch nach grünen Tests (manuell nur `main`) | manuell, nur `main` mit grünen Tests, nach Staging und Checkliste |
| Datenbank | Sail `mariadb:11.8` | `fct_staging` | `fct_production` |
| Mail | Log-Datei | Scaleway, alle Adressen (vor einem Lasttest per `MAIL_ALLOWED_DOMAINS` einschränken) | Scaleway, alle Adressen |
| Daten | Seeder | Testdaten | echte Daten, kein Seeder |

Domainwechsel (08.12.2026): Die neuen Adressen liegen im bestehenden Plesk-Abonnement `fanclubs-ticketing.de` und nutzen dieselben Verzeichnisse, deren Pfade den alten Namen behalten. Die alten Adressen leiten per 301 (nginx) weiter, bis die gekündigte alte Domain abgeschaltet wird. Der Server heißt seit demselben Tag `server.fanclub-ticketing.de`. Seit 11.12.2026 nutzt auch der Mail-Absender die neue Domain.

### Deploy-Ablauf (`deploy/deploy.sh`)

1. GitHub baut auf dem Runner (`composer --no-dev`, `npm run build`) und lädt per rsync nach `releases/<zeit>-<sha>`.
2. Auf dem Server: `.env` und `storage` aus `shared/` verlinken, DB-Dump nach `shared/backups/`; nur wenn Migrationen anstehen: Wartungsmodus an (`errors/503`); `migrate --force`, `optimize`.
3. Symlink `current` umstellen (atomar), Wartungsmodus aus, `queue:restart`, nur die letzten 3 Releases behalten. Scheitert ein Schritt, bleibt der Wartungsmodus an.
4. Rollback: `current` auf ein älteres Release zeigen lassen; Datenbank bei Bedarf aus dem Dump.

### Sicherungen

| Ebene | Was | Wie oft | Wo | Grenze |
| --- | --- | --- | --- | --- |
| Provider | ganzer vServer | täglich, Snapshots bei Bedarf | beim Hoster | Rücksicherung über den Hoster |
| Plesk | Konfiguration, Dateien, Datenbanken | täglich inkrementell, wöchentlich vollständig, 4 behalten | auf demselben Server | hilft nicht bei Verlust des Servers; Inhalte unverschlüsselt |
| Deploy | Datenbank der Umgebung | vor jeder Migration, 5 behalten, nach 30 Tagen gelöscht (`app:apply-retention`) | `shared/backups/` | nur Datenbank (keine Logos aus `shared/storage`); nach 30 Tagen ohne Deploy kein Dump mehr |
| Offen | externe Kopie per SFTP | – | anderer Anbieter, verschlüsselt | noch einzurichten |

### Messung und Leistung

Seit 05.12.2026, Details, Auswertung und Rückbau in `docs/performance.md`:

| Was | Wo | Aufbewahrung |
| --- | --- | --- |
| Antwortzeit je Anfrage (Apache `%D`, ohne IP und Query-String) | `~/logs/fanclub-ticketing.de/timing_log` bzw. `~/logs/staging.fanclub-ticketing.de/timing_log` (als `fct` lesbar) | 14 Tage |
| Langsame Datenbankabfragen ab 0,5 s (alle DBs des Servers) | `/var/log/mariadb-slow/slow.log` (nur root) | 14 Tage |
| Auslastung der PHP-FPM-Pools | `fct-fpm-status` (root, über den FPM-Socket, nicht per HTTP) | live |
| CPU, Last, RAM, Platte (`sar`) | `/var/log/sa`, jede Minute | 28 Tage |

Eckwerte des Servers: 4 vCPU (Xeon E5-2680 v3), 6 GB RAM; je Umgebung ein FPM-Pool `ondemand` mit höchstens 10 Prozessen; Anfragen laufen nginx → Apache (ModSecurity) → PHP-FPM. Engpass am Buchungsstart ist voraussichtlich die CPU; die Kapazität je Startfenster wird per Lasttest (k6 gegen Staging) bestimmt.

### Sicherheit (Kurzfassung, Grundlage für die TOM)

- HTTPS mit Let's Encrypt, HTTP leitet um; bis zum Livegang HTTP-Passwort vor der Produktion.
- Security-Header über die globale Middleware `SecurityHeaders`: kein Einbetten in Frames (`X-Frame-Options`, CSP `frame-ancestors`), `nosniff`, `Referrer-Policy: same-origin`, `Permissions-Policy`; HSTS nur in Produktion. Volle CSP mit `script-src` offen (Alpine braucht `unsafe-eval`; Alternative: CSP-Build `@alpinejs/csp`).
- Anmeldung ohne Passwörter: Einmalcode per Mail (gehasht, 10 Minuten, 5 Versuche); Admins und Kassenwarte zusätzlich TOTP. Code-Mails begrenzt je Adresse (3 in 10 Minuten, 10 am Tag) und je IP (60/Std.); an unbekannte Adressen zusätzlich still je IP, je Fanclub und insgesamt (`config/platform.php` `login_codes`), damit niemand den Mailversand missbraucht. Bekannte und gelistete Adressen sind davon nie betroffen. Rate-Limits auch für Buchungen (10/min) und die Freiplatz-Abfrage (30/min) je Konto.
- Sitzungen in der Datenbank (Tabelle `sessions`, 120 Minuten Leerlauf), „Gerät merken“ per Remember-Cookie 30 Tage. Auf „Mein Konto“ sieht jeder seine aktiven Sitzungen (Gerät grob aus dem User-Agent, keine IP-Anzeige) und kann sich auf allen anderen Geräten abmelden: andere Sitzungen werden gelöscht und `users.remember_token` erneuert, womit alle gemerkten Geräte ungültig werden; das aktuelle Gerät bleibt angemeldet. Gemerkte Geräte ohne aktive Sitzung tauchen in der Liste nicht auf.
- Mandantentrennung im Code erzwungen (fail closed), Tests dafür.
- Server: SSH nur per Schlüssel, je Zweck eigener Schlüssel; Datenbank nur über localhost; Fail2Ban; Plesk mit MFA.
- Geheimnisse nur in `shared/.env` auf dem Server (Rechte 600), nie im Repo.
- Admin-Aktionen im Audit-Log; Löschfristen automatisch (Scheduler).
- Zugriff des Plattform-Teams auf Fanclub-Daten nur über Support-Sitzungen (Anlass, befristet, an Fanclub gebunden, für den Fanclub sichtbar); Plattform-Konten sind nie Fanclub-Mitglieder. 2FA-Rücksetzung durch einen anderen Plattform-Admin.
- Bankverbindung des Fanclubs: Jede Änderung geht sofort per Mail (`BankAccountChangedMail`, IBAN maskiert) an alle aktiven Admins inkl. der ändernden Person sowie an Kontakt- und Rechtstexte-Adresse; in Support-Sitzungen nur lesbar (serverseitig geprüft).
- Vier-Augen-Ansatz beim Geld: Zahlungseingänge vermerkt nur, wer die Rolle Kassenwart hat (serverseitig geprüft, auch bei der Massenaktion); Support-Sitzungen nie. Vermerk und Rücknahme stehen im Audit-Log.
- Fanclub löschen nur für gesperrte Fanclubs und mit eingetipptem Namen; Nachweis im Audit-Log ohne Personendaten.
- Datei-Uploads (Fanclub-Logo): nur Fanclub-Admins und Plattform-Admins, nur PNG/JPG bis 1 MB und 3000 px, nie SVG (Skripte). Jedes Bild wird mit GD dekodiert und neu als PNG geschrieben (höchstens 256 px); Metadaten und angehängte Daten gehen dabei verloren, Nicht-Bilder scheitern. Gespeichert außerhalb von `public`, ausgeliefert nur über eine Route mit festem `Content-Type: image/png` und `nosniff`; der Dateiname kommt nie vom Nutzer. Rechte am Logo bestätigt der Hochladende per Pflicht-Häkchen (im Audit-Log).
- Bekannte Schwachstellen: Staging und Produktion teilen den Systembenutzer `fct`; Inhalte der Plesk-Sicherungen und der Datenbank liegen unverschlüsselt auf dem Server; keine externe Sicherung.

## 4. Offene Architekturthemen

- Externe Sicherung per SFTP (verschlüsselt, anderer Anbieter).
- Mailversand: Scaleway-Kontingent vor dem Livegang erhöhen, DMARC nach sauberen Berichten verschärfen (siehe `docs/mail-anbieter-vergleich.md`, `docs/offene-punkte.md`).
- Eigenes Plesk-Abonnement bzw. eigener Systembenutzer für Staging, sobald weitere Fanclubs dazukommen.
- Zahlungsabgleich per FinTS auf eigenem Banking-Server (Idee, rechtlich offen), siehe `docs/idee-bankabruf.md`.
- Externe Überwachung der Erreichbarkeit.
- Lasttest für den Buchungsstart und Dimensionierung (FPM-Pools, ggf. Hardware-Upgrade, Staging auf eigenen Server), siehe `docs/performance.md`.
