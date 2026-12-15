# Performance und Lasttest

Stand 05.12.2026. Anlass: Beim Testen auf Staging und Produktion hängt die Plattform ab und an. Dieses Dokument hält die Diagnose vom 05.12.2026 fest (nur lesend, per SSH als `fct`), bewertet die Hardware für den Buchungsstart und beschreibt den Lasttest.

## 1. Befunde vom 05.12.2026 (ca. 21:00)

### Server

| Punkt | Befund | Bewertung |
| --- | --- | --- |
| CPU | 4 vCPU, Intel Xeon E5-2680 v3 (Haswell, 2014, 2,5 GHz), OpenVZ-Container | alt, mäßige Einzelkernleistung; garantierte vs. geteilte Kerne beim Hoster unbekannt |
| Last | Load 0,10 / 0,20 / 0,22, `vmstat`: 99–100 % idle, `st` 0, `wa` 0 | Leerlauf |
| RAM | 6 GB, belegt ca. 0,8 GB, 5,3 GB verfügbar; Swap 1 GB, ungenutzt | reichlich |
| Platte | 493 GB, 2 % belegt | unkritisch |
| Prozesse | größte Verbraucher: MariaDB (180 MB RSS), 6× Apache (je ca. 130 MB), Plesk-Dienste, Fail2Ban, Imunify, Passenger | kein Ausreißer; keine anderen Projekte auf dem Server |
| Webserver | nginx → Apache (mit ModSecurity, Comodo-Regeln) → PHP-FPM über `proxy_fcgi`; auch `/build/assets/*` laufen über Apache (stehen im Apache-Log) | statische Dateien liefert nicht nginx direkt aus, das erzeugt unnötige Apache-Last |
| Webserver-Fehler | kein einziger 5xx-Status in den Zugriffslogs von Staging und Produktion (seit 28.11.); `proxy_error_log` nur ein falsches Basic-Auth-Passwort; `error_log` nur ModSecurity-Blockaden von Scannern (`/.env`, `/.git`) und ein Symlink-Fehler beim ersten Produktions-Deploy am 30.11. | keine Zeitüberschreitungen, keine abgebrochenen Upstreams |
| Logs | Plesk-Logs ohne Antwortzeit (Standard-Format); `sar`/sysstat nicht installiert; `/proc/user_beancounters` für `fct` nicht lesbar | Hänger lassen sich im Nachhinein nicht messen |

### PHP-FPM (Plesk, PHP 8.4)

Je Domain ein Pool, beide gleich eingestellt:

```
pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 10s
pm.max_requests = 0
memory_limit = 128M, max_execution_time = 30
opcache.enable = On, memory_consumption = 128, max_accelerated_files = 10000, validate_timestamps = On, jit = disable
realpath_cache_size = 4096K
```

- Höchstens 10 gleichzeitige PHP-Anfragen je Umgebung; die elfte wartet. Für den Testbetrieb reicht das, für den Buchungsstart ist es der erste Engpass (siehe 3.).
- `ondemand` mit 10 s Leerlauf: Nach jeder Pause startet FPM einen neuen Prozess. Das kostet ein paar Millisekunden, opcache bleibt im Master erhalten. Das erklärt keine spürbaren Hänger.
- Kein `pm.status_path` für die Domain-Pools, deshalb sieht man nicht, wie ausgelastet die Pools sind.

### MariaDB 11.8.10

| Einstellung / Zähler | Wert | Bewertung |
| --- | --- | --- |
| `innodb_buffer_pool_size` | 128 MB | reicht für die heutige Datenmenge (`fct_production` 1,1 MB); vor dem Livegang auf 512 MB–1 GB setzen (RAM ist frei) |
| `max_connections` / `Max_used_connections` | 151 / 9 | unkritisch; Obergrenze ist faktisch 2×10 FPM + Worker |
| `innodb_flush_log_at_trx_commit` | 1 | sicher, aber jede Schreibtransaktion wartet auf fsync; Sessions, Rate-Limiter und Cache schreiben bei **jeder** Anfrage (siehe 3.) |
| `slow_query_log` | OFF (`long_query_time` 10 s) | keine Daten über langsame Abfragen |
| `Slow_queries`, `Innodb_row_lock_waits`, `Innodb_row_lock_time_max` | 0 / 0 / 0 | keine Sperrkonflikte seit dem Neustart (ca. 5 Tage) |
| `Created_tmp_disk_tables` | 35.452 bei 462.000 Abfragen | auffällig hoch, vermutlich von Plesk/`information_schema`; beim Lasttest beobachten |
| `performance_schema` | OFF | Details zu Wartezeiten fehlen |
| Isolation | REPEATABLE-READ mit Snapshot-Isolation | wie vorgesehen |

### Anwendung

| Punkt | Befund |
| --- | --- |
| Treiber | Session, Cache und Queue in der Datenbank (beide Umgebungen); Config, Routes, Events und Views gecacht |
| Laravel-Logs | Produktion: seit 30.11. nur zwei Fehler (Abbruch bei interaktivem Befehl; DB nicht erreichbar am 30.11. 22:31 während des MariaDB-Upgrades). Staging: dasselbe und zwei Warnungen „Mail nicht gesendet: Domain nicht erlaubt“ |
| Queue | `jobs` 0, `failed_jobs` 0, kein Rückstand |
| Cron/Scheduler | je Umgebung minütlich `schedule:run`, darin `queue:work --stop-when-empty --max-time=50` (`withoutOverlapping`, im Hintergrund). Ein Lauf kostet ca. 0,45 s CPU (Kaltstart ohne CLI-opcache), vier Prozesse pro Minute auf 4 Kernen. Erzeugt **keine** messbaren Spitzen. |
| Grundlaufzeit | `/up` über den HTTP-Kernel auf Staging: Kaltstart 220 ms, warm ca. 2–3 ms (ohne Middleware-Stack der Fanclub-Seiten); `select 1` 0,23 ms |
| Mailversand | Login-Code-Mail (`LoginController`) und Support-Formular gehen **synchron** per SMTP an Brevo, alle anderen Mails über die Queue. STARTTLS-Handshake zu `smtp-relay.brevo.com:587` vom Server: 0,22–0,24 s (5 Messungen). Mit Anmeldung und Versand also ca. 0,5–1 s pro Login-Code, solange Brevo normal antwortet. |
| Queue-Verzögerung | Mails aus der Queue gehen bis zu 60 s später raus (Worker startet nur minütlich), das ist so gewollt |
| Deploys | Am 05.12. vier Deploys auf Staging (19:01, 19:47, 19:57, 20:57) und zwei auf Produktion (17:25, 20:49) |

### Zugriffslog-Abgleich (Produktion, 05.12. 18–21 Uhr)

Abläufe sehen normal aus: `POST /anmelden` und das folgende `GET /anmelden/code` liegen innerhalb einer Sekunde, ebenso Buchung (`POST …/buchen` 18:47:59 → Fahrtseite 18:48:00) und 2FA. Die Freiplatz-Abfrage kommt pünktlich alle 15 s. Wiederholte Aufrufe derselben Seite nach 5–9 s gibt es (z. B. `/rambasamba/admin` 20:26:12 und 20:26:21), sie passen aber auch zu normaler Navigation. Mehrere Code-Eingaben hintereinander (20:22:05, 20:22:24, 20:23:12, dann neuer Code 20:23:24) sprechen eher für Warten auf die Code-Mail als für einen hängenden Server.

### Ergebnis der Diagnose

1. **Die Hardware ist nicht die Ursache der beobachteten Hänger.** CPU im Leerlauf, RAM frei, keine Fehler, keine Sperrkonflikte, keine Zeitüberschreitungen, kein Queue-Stau, kein anderes Projekt auf dem Server. Der minütliche Cron erzeugt keine nennenswerte Last.
2. Eine eindeutige Ursache ist mit den vorhandenen Logs **nicht nachweisbar**, weil weder Apache noch nginx Antwortzeiten protokollieren und der Slow-Query-Log aus ist. Wahrscheinliche Kandidaten, in dieser Reihenfolge:
   - **Warten auf Mails** (Login-Code über Brevo, GMX sortiert in den Spam, siehe `docs/offene-punkte.md`; Bestätigungsmails bis 60 s über die Queue). Fühlt sich wie ein Hänger an, der Server ist aber fertig.
   - **Deploys während des Testens** (sechs am 05.12.): Kurz nach dem Umschalten kompiliert opcache den neuen Release neu (Kaltstart ca. 0,2–0,5 s je Prozess). Bei Migrationen kommt der Wartungsmodus dazu; 503-Antworten stehen aber keine im Log.
   - **Plesk-Neustarts von Apache** (Zertifikate, Konfigurationsänderungen, Log-Rotation gegen 03:57; der laufende Apache-Prozess startete am 05.12. gegen 06:25). Während eines Graceful-Restarts warten Anfragen kurz.
   - **Synchroner SMTP-Versand des Login-Codes**: normal 0,5–1 s. Antwortet Brevo langsam, hängt die Anmeldung bis zum Socket-Timeout (60 s), und der FPM-Prozess ist so lange blockiert.
3. Um den nächsten Hänger zu belegen, brauchen wir Antwortzeiten im Log und vom Nutzer Uhrzeit und Seite, wenn es hängt. Die Antwortzeiten liefern seit 05.12.2026 abends M1–M4 (siehe 2.).

## 2. Empfehlungen

Serveränderungen nur nach Freigabe durch den Nutzer (CLAUDE.md). Code-Änderungen nur in der Sitzung, die gerade Code ändert.

### Messbarkeit (M1–M4, umgesetzt 05.12.2026 21:18–21:20, vom Nutzer freigegeben)

Gesetzt als root über das SSH-Terminal in Plesk. Alles ist klein und umkehrbar, die Dienste liefen danach normal (httpd, nginx, mariadb, FPM aktiv).

| Nr. | Was | Dateien / Ort | Auswerten |
| --- | --- | --- | --- |
| M1 | Slow-Query-Log ab 0,5 s mit Ausführungsplan (`log_slow_verbosity=query_plan`), sofort per `SET GLOBAL` und dauerhaft | `/etc/my.cnf.d/zz-fct-slow-log.cnf`; Log `/var/log/mariadb-slow/slow.log` (nur root/mysql lesbar, enthält Abfragen aller DBs inkl. Plesk und Werte in den Abfragen); Rotation `/etc/logrotate.d/fct-mariadb-slow` (täglich, 14 Tage) | root: `less /var/log/mariadb-slow/slow.log` |
| M2 | Antwortzeit je Anfrage aus Apache (`%D` in µs, enthält die PHP-Zeit), ohne IP und ohne Query-String. Nicht in nginx: dort schaltet Plesk das Logging in den Proxy-Locations ab (`access_log off`). | `/var/www/vhosts/system/<domain>/conf/vhost_ssl.conf` (entspricht „Zusätzliche Apache-Direktiven für HTTPS“ in Plesk, beide Domains); Log `…/system/<domain>/logs/timing_log`, per Hardlink für `fct` lesbar unter `~/logs/fanclub-ticketing.de/timing_log` und `~/logs/staging.fanclub-ticketing.de/timing_log` (seit 08.12.2026; die Logs der alten Domains unter `~/logs/timing_log` und `~/logs/staging.fanclubs-ticketing.de/timing_log` bleiben leer, weil nginx vorher weiterleitet); Rotation `/etc/logrotate.d/fct-timing-log` (täglich, 14 Tage) | Format `Zeit Methode "Pfad" Status Bytes µs`; langsame Anfragen: `awk '$NF > 1000000' ~/logs/fanclub-ticketing.de/timing_log` |
| M3 | FPM-Status für beide Pools (`pm.status_path = /fpm-status`), nur über den Socket erreichbar, nicht über HTTP | Plesk-PHP-Einstellungen „Zusätzliche Direktiven“ (`[php-fpm-pool-settings]`, gesetzt mit `plesk bin site --update-php-settings … -additional-settings`); Paket `fcgi` (EPEL, 47 kB, ohne Abhängigkeiten); Skript `/usr/local/bin/fct-fpm-status` (root, seit 08.12.2026 für die Pools der neuen Domains) | root: `fct-fpm-status` bzw. `fct-fpm-status full`; wichtig: `listen queue`, `max active processes`, `max children reached` |
| M4 | `sysstat` (Pakete sysstat, lm_sensors-libs, pcp-conf, pcp-libs aus AppStream), Messung **jede Minute** statt alle 10 Min. | Timer-Override `/etc/systemd/system/sysstat-collect.timer.d/fct-1min.conf`; Daten `/var/log/sa` (28 Tage, keine Personendaten) | `sar -u` (CPU), `sar -q` (Last, Warteschlange), `sar -r` (RAM), `sar -d` (Platte), `sar -f /var/log/sa/saDD` für einen Vortag |

Nebenwirkung: Beim Setzen von M3 hat Plesk beide FPM-Pools neu gestartet (21:19:43), bei M2 Apache neu geladen. Bei der Umsetzung blieb `/tmp/cc-diag.txt` mit Diagnoseausgaben zurück (root, harmlos; kann gelöscht werden).

Rückbau: die genannten Dateien löschen, `plesk bin site --update-php-settings <domain> -additional-settings <leere Datei>`, `plesk sbin httpdmng --reconfigure-domain <domain>`, `SET GLOBAL slow_query_log=0`, `dnf remove sysstat fcgi` (Abhängigkeiten vorher prüfen).

Hinweis: Plesk hat zusätzlich die Erweiterung „Monitoring“ installiert (Verlauf von CPU, RAM, Platte in der Oberfläche); beim nächsten Hänger dort ebenfalls nachsehen.

### Vor dem Livegang (Konfiguration)

| Nr. | Maßnahme | Begründung |
| --- | --- | --- |
| K1 | Plesk: „Statische Dateien direkt durch nginx ausliefern“ für beide Domains; für `/build/` lange Cache-Header (`Cache-Control: public, max-age=31536000, immutable`, Dateinamen haben Hashes) | Heute fragt jeder Seitenaufruf ca. 10 Assets über Apache nach (304). Am Buchungsstart wären das zehntausende unnötige Apache-Anfragen. |
| K2 | `innodb_buffer_pool_size` 1 GB | RAM ist frei, schadet nie |
| K3 | FPM Produktion: `pm = static` oder `dynamic`, `max_children` nach Lasttest (Startwert 24; je Prozess ca. 40–60 MB, also ca. 1,5 GB); Staging auf 4 begrenzen | Staging und Produktion teilen sich CPU und RAM; Staging braucht wenig. `static` spart den Start neuer Prozesse genau in der Spitze. |
| K4 | `opcache.validate_timestamps=0` in Produktion, dafür FPM-Reload im Deploy | Spart `stat()`-Aufrufe je Anfrage. Der Reload braucht root bzw. Plesk-Rechte, `fct` darf das nicht. Erst nach Klärung, sonst laufen nach dem Deploy alte Dateien weiter. |
| K5 | Lasttests auf Staging nach dem Livegang nur in abgesprochenen Fenstern, nie in der Nähe eines Buchungsstarts | Staging läuft auf demselben Server wie die Produktion. |

### Im Code (spätere Aufgabe, Reihenfolge nach Lasttest)

| Nr. | Maßnahme | Wirkung |
| --- | --- | --- |
| C1 | Freiplatz-Abfrage entlasten: Belegung je Fahrt 2–5 s cachen (die Anzeige ist ohnehin nur ein Hinweis, `PlaceOrder` prüft unter `BookingLock`), Intervall mit Zufallsanteil (z. B. 15–25 s), bei ausgebuchter oder geschlossener Fahrt nicht mehr abfragen | Größter Hebel: diese Anfrage ist am Buchungsstart die häufigste |
| C2 | Session nicht bei jeder Freiplatz-Abfrage schreiben, und den Rate-Limiter nicht im DB-Cache führen (eigener Store, z. B. Datei oder APCu bzw. Redis, falls installiert) | Heute kostet jede Abfrage mehrere Schreibtransaktionen mit fsync (Session-Update, Rate-Limiter-Zähler mit Zeilensperre) |
| C3 | Login-Code nicht mehr synchron per SMTP: HTTP-API des Mailanbieters mit kurzem Timeout (z. B. 5 s) und sauberer Fehlermeldung, oder eigener Worker (Problem: ohne Prozessmanager nur minütlich) | Ein langsamer Mailanbieter blockiert sonst FPM-Prozesse. Bei 10 Prozessen genügen 10 gleichzeitige Anmeldungen. Passt zum Anbieterwechsel (Scaleway). |
| C4 | Bestätigungsmails nach dem Buchungsstart: Durchsatz des minütlichen Workers messen; bei Rückstand Worker zweimal je Minute oder parallel starten | 600 Bestellungen × ca. 0,5 s SMTP = 5 Min. Verzögerung |
| C5 | Redis als Cache/Session/Queue (Paket auf dem Server, kein Docker) | Erst wenn der Lasttest zeigt, dass die DB-Schreiblast der Engpass ist |

### Hardware

- **Heute nicht aufrüsten.** Für Testbetrieb und Diagnose gibt es keinen Hinweis auf zu wenig CPU oder RAM.
- Für „2.000 Mitglieder je Startfenster“ ist die CPU der wahrscheinliche Engpass (4 ältere Haswell-Kerne, dazu Apache mit ModSecurity vor PHP). Grobe Schätzung siehe 3.: Ohne die Maßnahmen C1/C2 liegt die Freiplatz-Abfrage allein schon in der Größenordnung der CPU-Kapazität. **Entscheidung nach dem Lasttest**, nicht vorher.
- Vorab beim Hoster klären: Sind die 4 vCPU garantiert oder geteilt (OpenVZ), was kosten 8 vCPU / 8–12 GB, geht das Upgrade ohne Umzug und Ausfall, und darf man auf dem vServer Lasttests fahren?
- Später, wenn mehrere Fanclubs live sind: Staging auf einen eigenen kleinen Server verlegen, damit Tests und Deploys nie die Produktion bremsen.

## 3. Kapazität: grobe Rechnung für den Buchungsstart

Annahmen: 2.000 Mitglieder in Fanclubs mit Start im selben 30-Minuten-Fenster, davon 60 % (1.200) mit offenem Buchungsformular in den ersten Minuten.

| Last | Rechnung | Anfragen/s |
| --- | --- | --- |
| Freiplatz-Abfrage | 1.200 offene Formulare / 15 s | ca. 80 |
| Seitenaufrufe zum Start (Reload bei „Jetzt geöffnet“, Fahrtseite) | 1.200 in den ersten 60 s, Spitze in 10 s | 20 Mittel, bis 120 in der Spitze |
| Buchungen | 50 % buchen in den ersten 3 Min., je Fanclub serialisiert über `BookingLock` | ca. 3–5 |
| Login-Codes (vergessen/abgelaufen) | 10–20 % in den ersten Minuten, synchron SMTP 0,5–1 s | 1–2, aber blockierend |

Bei geschätzt 20–40 ms CPU je dynamischer Anfrage (Fanclub-Seiten mit Session, Auth, Mandant, Rate-Limiter, Belegung) schaffen 4 Kerne theoretisch ca. 100–200 Anfragen/s, ohne Apache- und ModSecurity-Anteil. Mit 10 FPM-Prozessen ist bei 80–200 Anfragen/s keine Reserve. **2.000 je Fenster ist auf der heutigen Hardware also knapp und muss gemessen werden.** Die Obergrenze für das Startzeit-Raster (`docs/offene-punkte.md`) legen wir aus dem Lasttest fest.

## 4. Lasttest-Konzept

### Werkzeug

**k6** (Grafana) als Docker-Image `grafana/k6` in WSL (Docker Desktop ist vorhanden). Keine Installation unter Windows. Skripte in JavaScript im Repo unter `loadtest/` (z. B. `loadtest/booking-start.js`). Ergebnisse als JSON/CSV-Zusammenfassung. Ein Grafana-Dashboard ist nicht nötig.

Alternativen (nicht empfohlen): Locust (Python, braucht mehr Rechner für dieselbe Last), JMeter (Java, schwerfällig), Artillery (Node, ähnlich k6).

Lastquelle: zuerst der eigene Rechner (WSL). Für mehr als ca. 300 Anfragen/s oder wenn die Heimleitung begrenzt, eine kurzlebige Cloud-VM in Deutschland (z. B. Hetzner, stündlich abgerechnet, k6 per Docker), nach dem Test löschen. Eine Quell-IP genügt; Fail2Ban vorher prüfen, damit die Test-IP nicht gesperrt wird (Freigabe nur befristet).

### Ziel und Grenzen

- Nur gegen **Staging**. Gegen Produktion nie ohne ausdrückliche Freigabe. Nach dem Livegang auch Staging nur in abgesprochenen Fenstern, weil derselbe Server.
- Während des Tests keine Deploys (Staging und Produktion) und keine Plesk-Sicherung (läuft 00:00).
- Basic-Auth von Staging: Zugangsdaten als Umgebungsvariable beim Start von k6 (gibt der Nutzer selbst ein), nie im Skript oder Repo.
- Abbruch, sobald die Fehlerquote über 5 % liegt, p95 über 5 s steigt oder die Produktion spürbar leidet (Kontroll-Abfrage gegen die Produktion alle 10 s).

### Voraussetzungen (App, in der Code-Sitzung umzusetzen)

**Umgesetzt am 05.12.2026, lokal gegen Sail erprobt, auf Staging noch nicht ausgeführt:** `app:loadtest-seed`, `app:loadtest-report` (Überbuchungsprüfung), `app:loadtest-cleanup` und die k6-Skripte `baseline.js` (S0), `availability.js` (S1, S5), `booking-start.js` (S2–S4) mit `loadtest/run.sh`. Bedienung: `loadtest/README.md`. Lokaler Probelauf: 40 Mitglieder auf 2 Fanclubs, Kontingent 20 je Fahrt, 34 Buchungen in 20 s, Warteliste gefüllt, keine Überbuchung, keine Fehler.

1. **Testdaten-Befehl nur für Staging/lokal**, z. B. `php artisan app:loadtest-seed {fanclubs=2} {members=1000}`. Er legt Fanclubs `lasttest-1…n` mit N aktiven Mitgliedern und je einer Fahrt an (Kontingent z. B. 300, Warteliste an, Buchungsstart in X Minuten) und erzeugt für jedes Mitglied eine gültige Sitzung (Zeile in `sessions` plus Cookie-Wert). Ausgabe: CSV mit Cookie je Mitglied, ohne Personendaten. Der Befehl verweigert die Ausführung, wenn `APP_ENV=production`. Ohne ihn müsste jeder virtuelle Nutzer den Login-Code aus dem Log holen; das testet den Mailweg statt der Buchung.
2. **Aufräum-Befehl** `app:loadtest-cleanup` (löscht die Lasttest-Fanclubs über `DeleteFanclub`).
3. Mails für Testadressen (`@example.test`) dürfen nicht rausgehen: vor dem Test `MAIL_ALLOWED_DOMAINS` auf Staging setzen (seit 15.12.2026 leer, siehe `loadtest/README.md`). Dadurch misst der Test den SMTP-Weg nicht; den separat messen (Szenario S6).

### Vorbereitung auf dem Server (Freigabe nötig)

- M1–M4 sind aktiv (seit 05.12.2026).
- Während des Tests mitschreiben (nur lesend, Ausgabe in `~/loadtest-<datum>/`): `vmstat 5` und `timing_log` (als `fct`), `SHOW GLOBAL STATUS` alle 10 s (`Threads_running`, `Innodb_row_lock_waits`, `Innodb_row_lock_time`, `Questions`), dazu als root `fct-fpm-status` alle 10 s und anschließend `sar` für den Zeitraum.
- Einmalig messen: fsync-Latenz der Platte (`dd … oflag=dsync` oder `fio` mit kleiner Datei im Home), weil jede Commit-Transaktion darauf wartet.

### Szenarien

| Nr. | Szenario | Ablauf | Zweck |
| --- | --- | --- | --- |
| S0 | Grundlinie | 1 Nutzer, je 20× Startseite, Fahrtseite, `/plaetze`, Buchung, Admin-Bestellübersicht mit 300 Bestellungen | Antwortzeit je Seite ohne Last, Vergleich für alle weiteren Läufe |
| S1 | Freiplatz-Abfrage, Stufen | 250 → 500 → 1.000 → 1.500 → 2.000 → 3.000 eingeloggte Mitglieder, je Stufe 5 Min., jeder fragt alle 15 s mit zufälligem Versatz `/plaetze` ab | Wo kippt p95? Wie viele FPM-Prozesse, wie viel CPU? |
| S2 | Buchungsstart (Hauptszenario) | N Mitglieder (1.000, 2.000, 3.000) auf 2 Fanclubs verteilt warten auf der Fahrtseite (Abfrage alle 15 s). Zum Startzeitpunkt laden 80 % innerhalb von 10 s die Seite neu (Reload nach „Jetzt geöffnet“), 50 % buchen innerhalb von 3 Min. 1–4 Tickets, Rest fragt weiter ab. Dauer 10 Min. | Realistische Spitze; Wartezeit auf `BookingLock`; Überbuchung ausgeschlossen? |
| S3 | Ein großer Fanclub | wie S2, aber alle N in einem Fanclub | schlimmster Fall für die Sperre auf die Fanclub-Zeile (alle Buchungen seriell) |
| S4 | Warteliste | Kontingent 100, 500 Buchende | Nachrücken (`PromoteWaitlist`) vor jeder Neubuchung unter der Sperre: wie lange hält die Sperre? |
| S5 | Dauerlast | 1.000 Mitglieder fragen 30 Min. ab, 2 Buchungen/s | Speicherlecks, wachsende Tabellen (`sessions`, `cache`, `jobs`), Queue-Abbau |
| S6 | Mailweg | 20 Login-Codes in 10 s an erlaubte Testpostfächer (gmx.de, gmail.com), plus Queue mit 300 Bestätigungsmails | Dauer des synchronen Versands, Durchsatz des minütlichen Workers, Brevo-Limits |

### Messgrößen und Zielwerte (Vorschlag)

| Messgröße | Ziel |
| --- | --- |
| `/plaetze` | p95 < 300 ms, p99 < 1 s |
| Fahrtseite (GET) | p95 < 800 ms |
| Buchung (POST bis Weiterleitung) | p95 < 2 s, p99 < 5 s |
| Fehler (5xx, Timeouts) | < 0,1 % |
| Überbuchung | 0, geprüft per SQL nach jedem Lauf (aktive Tickets je Kategorie ≤ Kontingent, Busplätze ≤ gesamt) |
| CPU | < 70 % im Mittel der Spitze |
| `Innodb_row_lock_time` je Buchung | < 200 ms im Mittel |
| Queue | Bestätigungsmails spätestens 5 Min. nach der Buchung |

Die Obergrenze für das Startzeit-Raster (`LAUNCH_SLOT_CAPACITY`, seit 15.12.2026 im Code, Startwert 2.000) ist die größte Mitgliederzahl, bei der S2 und S3 alle Ziele einhalten, minus 30 % Sicherheitsabstand.

### Ablauf

1. Voraussetzungen umsetzen (Testdaten-Befehl, k6-Skripte unter `loadtest/`), lokal gegen Sail mit wenigen Nutzern ausprobieren.
2. Hoster-Fragen klären (M1–M4 sind erledigt).
3. Testtermin abends unter der Woche, Deploy-Stopp. S0 → S1 → S2 mit 1.000 → S3 → S4 → S2 mit 2.000/3.000 → S5 → S6.
4. Ergebnisse in diesem Dokument eintragen (Tabelle je Szenario: Anfragen/s, p50/p95/p99, Fehler, CPU, Sperrzeiten).
5. Maßnahmen C1/C2/K1/K3 umsetzen, S1/S2 wiederholen, Unterschied festhalten.
6. Danach entscheiden: Obergrenze je Startfenster und ob die Hardware aufgerüstet werden muss.
7. Aufräumen: `app:loadtest-cleanup`, Fail2Ban-Ausnahme entfernen, ggf. Cloud-VM löschen.

## 5. Offene Fragen

- Wann genau und auf welcher Seite hing es (Uhrzeit, Umgebung, Seite, Dauer)? Damit lassen sich die Logs gezielt prüfen.
- Hoster: garantierte vs. geteilte vCPU, Preis und Ablauf eines Upgrades, Lasttests erlaubt?
- Sollen Antwortzeiten dauerhaft geloggt werden (M2), oder nur bis zum Livegang? Wenn dauerhaft: in Datenschutzerklärung/TOM unter „technische Logs, 14 Tage“ führen (enthält keine IP, aber Pfade mit Fanclub-Slug und IDs).
