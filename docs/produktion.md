# Produktionsumgebung – Plan und Checkliste

Stand: 08.12.2026 (Domain umgestellt, vorher `fanclubs-ticketing.de`). Ziel: `https://fanclub-ticketing.de` wird so aufgebaut wie Staging, aber mit eigenen Daten, eigenem Mail-Schlüssel und manuellem Deploy, und bleibt bis zum Livegang hinter einem HTTP-Passwort.
Keine Passwörter oder Schlüssel in diese Datei schreiben. Jede Änderung am Server vorher bestätigen lassen; Belegung in `~/code/server/SERVER.md` mitpflegen.

## Leitplanken bis zum Livegang

- HTTP-Passwort (Plesk) vor der ganzen Domain, bis der erste Fanclub startet.
- Keine Einschränkung der Mail-Domains (`MAIL_ALLOWED_DOMAINS` leer). Deshalb nur mit echten Adressen testen, die dir oder den Fanclubs gehören.
- Kein Seeder, keine Testkonten `@example.test`. Daten nur über die Oberfläche bzw. `app:platform-admin`.
- Vor dem Livegang Testdaten gezielt entfernen (Fanclubs, Fahrten, Bestellungen) oder die Datenbank einmal neu aufsetzen (`migrate:fresh` ohne `--seed`, danach `app:platform-admin`).
- Deploy nur manuell und nur für Commits mit grünem „Tests“-Lauf auf `main`.

## Vor jedem Produktions-Deploy: Staging-Checkliste

Staging ist die Prüfstufe. Ein Commit geht erst auf Produktion, wenn er auf Staging lief und diese Liste abgehakt ist (etwa 10 Minuten). `deploy-production.yml` bricht ab, wenn derselbe Commit nicht erfolgreich auf Staging deployt wurde oder das Häkchen „Staging-Checkliste erledigt“ fehlt.

1. Auf Staging läuft der Commit, der auf Produktion soll (GitHub → Actions → „Deploy staging“ grün für diesen SHA).
2. **Mitglied:** Anmelden mit eigener Adresse (`@cuadrum.de` oder `@gmx.de`, nur diese Domains bekommen auf Staging Mail): Code-Mail kommt an.
3. **Buchung:** Fahrt öffnen, freie Plätze werden angezeigt, Buchung absenden: Bestätigungsmail kommt an (prüft Queue und Cron).
4. **Admin:** Anmeldung mit 2FA, Bestellübersicht der Fahrt lädt, eine Zahlungsaufforderung senden: Mail mit GiroCode kommt an.
5. **Plattform:** `/plattform` mit 2FA, Fanclub-Liste und eine Detailseite laden.
6. **Geänderte Funktion:** das, was der Commit ändert, gezielt auf Staging durchspielen.
7. **Fehler:** keine neuen Einträge der Stufe `ERROR` im Log, keine fehlgeschlagenen Jobs (Prüfung nur lesend als `fct`, Ubuntu):
   `ssh fct@server.fanclub-ticketing.de 'cd /var/www/vhosts/fanclubs-ticketing.de/staging.fanclubs-ticketing.de/current && grep -c "\.ERROR" storage/logs/laravel-$(date +%F).log; /opt/plesk/php/8.4/bin/php artisan queue:failed'`
8. Zeitpunkt: nicht während oder kurz vor einem Buchungsstart. Enthält der Commit Migrationen, ist die Seite einige Sekunden im Wartungsmodus.
9. Erst dann „Deploy production“ mit Häkchen starten.

Bei einem dringenden Fix gilt dieselbe Liste in Kurzform: Punkte 1, 2, 6 und 7.

## Zielbild

| | Staging | Produktion |
| --- | --- | --- |
| URL | `staging.fanclub-ticketing.de` | `fanclub-ticketing.de`, `www` → 301 auf ohne `www` |
| Verzeichnis | `…/staging.fanclubs-ticketing.de/{releases,shared,current}` | `…/httpdocs/{releases,shared,current}` |
| Docroot | `…/current/public` | `…/httpdocs/current/public` |
| Datenbank | `fct_staging` | `fct_production`, Benutzer `fct_production`, nur localhost |
| Deploy | automatisch nach grünen Tests | `deploy-production.yml`, nur manuell (`workflow_dispatch`), nur nach erfolgreichem Staging-Deploy desselben Commits und abgehakter Checkliste |
| Mail | Scaleway TEM, Schlüssel `staging`, nur erlaubte Domains | Scaleway TEM, Schlüssel `production`, keine Einschränkung |
| Cron | minütlich `schedule:run` (Staging) | zusätzlich minütlich `schedule:run` (Produktion) |
| `.env` | `APP_ENV=staging`, `LOG_LEVEL=debug` | `APP_ENV=production`, `LOG_LEVEL=warning`, `APP_DEBUG=false` |

Systembenutzer bleibt `fct` (gleiches Plesk-Abonnement). Folge: Staging und Produktion sind nicht voneinander isoliert; wer Staging übernimmt, kann die Produktions-`.env` lesen. Für den Start vertretbar, vor weiteren Kunden-Fanclubs neu bewerten (eigenes Abonnement für Staging).

## Phasen

### 0. Vorbedingungen

- [x] Datensicherung geklärt: Der Provider sichert den Server täglich, dazu läuft in Plesk eine tägliche inkrementelle Sicherung. Diese liegt allerdings auf demselben Server.
- [ ] Später: Plesk-Sicherung zusätzlich per SFTP auf einen externen Speicher legen, damit eine Kopie außerhalb des Servers existiert. Vor dem Livegang erledigen oder bewusst zurückstellen.
- [x] MariaDB 10.5 → 11.8.10 am 30.11.2026 über das Plesk-Upgrade-Tool (vorher Provider-Snapshot, vollständige Plesk-Sicherung, Dumps beider Datenbanken; `bind-address` in `/etc/my.cnf` vorher von `::ffff:127.0.0.1` auf `127.0.0.1` gestellt, Plesk KB 23816515440407). Sail und `tests.yml` nutzen `mariadb:11.8`, `deploy.sh` nutzt `mariadb-dump`.
- [ ] Mailversand-Kapazität vor dem Livegang entscheiden. **Entschieden 07.12.2026, umgesetzt 11.12.2026: Scaleway TEM** (Essential, Standardkontingent 10.000 Mails/Monat; vor dem Livegang Erhöhung beantragen, siehe `docs/mail-anbieter-vergleich.md`). Historie: Stand 30.11.2026: Brevo-Free mit **300 Mails pro Tag** (in Brevo unter „Nutzung und Paket“ geprüft: „298 verbleibende E-Mails bis 30/11/2026“, also Tageskontingent). Engpass ist der Buchungsstart: Login-Codes müssen sofort ankommen, sonst kann niemand buchen. Optionen:
  - Brevo-Abo (ohne Tageslimit, Versandprotokoll und Reputation bleiben bei Brevo, Umstellung ohne Code-Änderung).
  - Mailserver des Providers (webspace-verkauf.de hat zugestimmt): kein weiterer Auftragsverarbeiter, aber Zustellbarkeit selbst sicherstellen (DKIM in Plesk + DNS beim Hoster, Reverse-DNS der Server-IP, Blacklists beobachten, keine Versandlogs/Bounces wie bei Brevo).
  - Laravel-Failover-Mailer (Brevo zuerst, bei Fehler lokaler Server) als Notlösung; setzt DKIM für beide Wege voraus.

### 1. Repository (lokal, ohne Server)

- [x] `.env.production.example` (aus `.env.staging.example`: `APP_ENV=production`, `APP_URL`, DB `fct_production`, `LOG_LEVEL=warning`, `MAIL_ALLOWED_DOMAINS=` leer).
- [x] `deploy-production.yml`: nur `workflow_dispatch` (optional mit Commit-SHA), prüft, dass der Commit auf `main` liegt und der „Tests“-Lauf dafür grün war; Secrets `PRODUCTION_SSH_KEY`, `PRODUCTION_SSH_KNOWN_HOSTS`, `PRODUCTION_SSH_TARGET`, `PRODUCTION_PATH`. Build und Upload für beide Umgebungen im wiederverwendbaren Workflow `deploy.yml`.
- [x] `deploy/deploy.sh`: vor `migrate --force` DB-Dump nach `shared/backups/` (gzip, nur für `fct` lesbar, die letzten 5 behalten; Zugangsdaten über temporäre Optionsdatei, gelesen über Laravels Konfiguration und escaped, beliebige Passwörter möglich). Schlägt der Dump fehl, bricht das Deploy vor der Migration ab. Gilt für Staging und Produktion.
- [x] `CLAUDE.md` ergänzt; `docs/zugaenge-und-rollen.md` folgt mit der Einrichtung auf dem Server.

### 2. Server (jeder Schritt mit Bestätigung)

Erledigt am 30.11.2026.

- [x] Plesk: HTTP-Passwortschutz für `fanclubs-ticketing.de` (Benutzer `vorab`), gesetzt bevor Code lag.
- [x] Plesk: Datenbank `fct_production` mit Benutzer `fct_production` (Passwort setzt du).
- [x] Verzeichnisse `httpdocs/{releases,shared/storage}` anlegen, `shared/.env` aus der Vorlage; `APP_KEY` neu erzeugen (nicht den von Staging), Brevo-Schlüssel `production` per verdecktem Eingabeskript.
- [x] Neuer Deploy-Schlüssel `github-actions-deploy-production` in `~fct/.ssh/authorized_keys`, Secrets in GitHub.
- [x] Erster Deploy per Hand anstoßen; danach Docroot auf `httpdocs/current/public` (Laravel Toolkit) und Passwortschutz erneut prüfen.
- [x] SSL: Let's Encrypt für `fanclubs-ticketing.de` und `www` gültig, HTTP → HTTPS per 301; bevorzugte Domain ohne `www` (Weiterleitung hinter dem Passwort noch nicht geprüft).
- [x] Domainwechsel am 08.12.2026: `fanclub-ticketing.de` mit `www` im selben Abonnement (gleicher Docroot, ohne Mail-Dienst), Passwortschutz `vorab`, Let's Encrypt, `www` → ohne `www` geprüft, `APP_URL` umgestellt; alte Adresse leitet per 301 weiter.
- [x] Cronjob im Abonnement: minütlich `/opt/plesk/php/8.4/bin/php …/httpdocs/current/artisan schedule:run`.
- [x] `php artisan app:platform-admin grossmann@cuadrum.de`; 2FA bei der ersten Anmeldung einrichten (siehe Abnahme).
- [x] `SERVER.md` (Belegung: DB, Cron, Schlüssel, Brevo-Schlüssel) aktualisieren.

### 3. Abnahme hinter dem Passwort

- [x] Login-Code kommt an (eigene Adresse), Plattform-Login mit 2FA (30.11.2026).
- [ ] Fanclub anfragen → freigeben → Admin-Login → Fahrt anlegen → Buchung mit zweitem eigenen Konto → Zahlungsaufforderung mit GiroCode → bezahlt → zugewiesen.
- [ ] Queue läuft (Mails außer Login-Code kommen an), `schedule:run` läuft (Cron-Mails bleiben aus), Logs landen in `shared/storage/logs`.
- [ ] Rücksicherung einmal testen: Dump in eine Test-DB einspielen.
- [ ] Rollback einmal testen (`current` auf vorheriges Release).

### 4. Livegang

- [ ] Rechtstexte final: Datenschutzerklärung geprüft, `LEGAL_PRIVACY_DRAFT=false`; AVV mit Hoster, Scaleway und dem ersten Fanclub unterschrieben (Details: Abschnitt „Recht und Datenschutz“).
- [ ] `_dmarc` ggf. von `p=none` auf `p=quarantine` anheben, wenn die Zustellung sauber ist (vorher `rua` für Berichte einrichten).
- [ ] Testdaten entfernen bzw. Datenbank neu aufsetzen (siehe Leitplanken).
- [ ] Technik-Header abschalten (Staging und Produktion): `x-powered-by: PHP/8.4.x` über `expose_php = Off` in den PHP-Einstellungen der Domain, `x-powered-by: PleskLin` in den Apache-/nginx-Einstellungen der Domain. Keine Lücke, verrät aber die genaue Version (gefunden 04.12.2026). Danach prüfen (Ubuntu): `curl -sI -u vorab https://fanclub-ticketing.de/impressum`.
- [ ] Suchmaschinen: Das Layout setzt auf allen Seiten `<meta name="robots" content="noindex">`. Für Startseite, Impressum und Datenschutz (Plattform) auf indexierbar umstellen, Fanclub-, Admin- und Plattformseiten bleiben `noindex`; dazu `robots.txt` prüfen. Umsetzung im Code, gefunden 04.12.2026.
- [ ] Postfächer `info@` und `support@fanclub-ticketing.de` (Entscheidung 04.12.2026: Microsoft 365 der CUADRUM). Domain in M365 und DNS (MX, SPF, Autodiscover, DKIM) fertig seit 15.12.2026 (`docs/hoster-mail-dns-2026-12.md`); Scaleway bleibt für `noreply@`. Freigegebene Postfächer angelegt am 15.12.2026; Empfang getestet, Test des Versands offen. Danach im Code: Kontaktadressen (Absage-Mail, Datenschutz) auf die neuen Postfächer, `Reply-To: support@` für Mails von `noreply@`; Belegung in `SERVER.md` nachtragen.
- [ ] Zugriffslogs: Sie enthalten volle IP-Adressen, die Anonymisierung in Plesk (Servereinstellungen, „IP-Adressen während der Protokollrotation … anonymisieren“) ist aus (gefunden 08.12.2026). Entscheiden: einschalten oder Frist und Zweck in Datenschutzerklärung und TOM festhalten.
- [ ] HTTP-Passwort entfernen.
- [ ] Erreichbarkeit überwachen (externer Uptime-Check, z. B. Brevo-unabhängig; keine Tracker auf den Seiten).

## Recht und Datenschutz (Stand 01.12.2026, keine Rechtsberatung – vor dem Livegang fachlich prüfen lassen)

Umgesetzt:
- Impressum `/impressum` (CUADRUM GmbH, `config/legal.php`).
- Datenschutzerklärung der Plattform `/datenschutz` und je Fanclub `/{slug}/datenschutz` (Fanclub als Verantwortlicher aus den Einstellungen); noch als Entwurf markiert (`LEGAL_PRIVACY_DRAFT`).
- Nur technisch notwendige Cookies (kein Cookie-Banner nötig), Schriften lokal, keine Tracker.
- Datenminimierung, Löschkonzept (Anonymisierung nach dem Spiel, Fristen für Login-Codes, Registrierungen, Audit-Log, Logs), Audit-Log der Admin-Aktionen.
- Rollen: Fanclub = Verantwortlicher, CUADRUM = Auftragsverarbeiter, Hoster und Scaleway (Mailversand) = Unterauftragsverarbeiter.

Offen:
- [ ] Datenschutzerklärung fachlich prüfen lassen (Datenschutzberater/Anwalt), danach `LEGAL_PRIVACY_DRAFT=false`.
- [ ] Microsoft 365 (Postfächer `support@`, `info@`; in den Entwürfen ergänzt am 15.12.2026): Datenstandort im Microsoft 365 Admin Center prüfen, Vertragspartner und geltendes DPA ablegen, Löschfrist für die Postfächer festlegen und einrichten, Zugriff und Mehr-Faktor-Anmeldung dokumentieren; Übermittlung in Drittländer und Rolle bei Supportanfragen rechtlich prüfen lassen.
- [ ] AVV-Vorlage CUADRUM ↔ Fanclub (Art. 28 DSGVO) mit Anlagen: Entwurf in `docs/recht/avv-vorlage.md` (Platzhalter füllen, prüfen lassen).
- [ ] TOM-Dokument (Art. 32): Entwurf in `docs/recht/tom.md` (Platzhalter füllen, bekannte Lücken bewerten, prüfen lassen).
- [x] Deploy-Dumps zusätzlich nach Alter löschen: `app:apply-retention` löscht täglich Dumps in `shared/backups` nach 30 Tagen (`config/platform.php` `deploy_backups`, per `.env` `DEPLOY_BACKUP_DAYS`/`DEPLOY_BACKUP_PATH`).
- [ ] AVV mit Webspace-Verkauf.de ISP e.K. für die Kundennummer von CUADRUM (Vertrag mit dem vServer) unterschreiben und ablegen (Vorlage des Hosters liegt vor, 14 Seiten, mit Anhang 1 Unterauftragnehmer v1.2 und Anhang 2 TOM v1.0); beim Hoster Rechenzentrum und Zertifizierung erfragen. Brevo-AVV (Teil der Nutzungsbedingungen) dokumentieren.
- [ ] Verzeichnis der Verarbeitungstätigkeiten als Auftragsverarbeiter (Art. 30 Abs. 2) für CUADRUM.
- [ ] Vertrag/Nutzungsbedingungen CUADRUM ↔ Fanclub (Leistung, Tarif, Laufzeit, Haftung, Verfügbarkeit) und kurze Nutzungsbedingungen für Mitglieder (Vertrag über Tickets kommt mit dem Fanclub zustande, nicht mit der Plattform).
- [ ] Hinweis auf die Datenschutzerklärung bei Registrierung und Fanclub-Anfrage prüfen (Art. 13).
- [ ] Barrierefreiheitsstärkungsgesetz (BFSG) prüfen: ob es für die Plattform gilt (Kleinstunternehmen-Ausnahme, B2C-Dienst des Fanclubs); unabhängig davon Ziel WCAG 2.1 AA.
