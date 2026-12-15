# Lasttest mit k6

Konzept, Szenarien und Zielwerte: `docs/performance.md` → Abschnitt 4. Hier steht nur, wie man die Werkzeuge bedient.

k6 läuft als Docker-Container (`grafana/k6`), unter Windows wird nichts installiert. Ergebnisse landen als JSON in `loadtest/results/` (nicht eingecheckt).

## Bausteine

| Teil | Zweck |
| --- | --- |
| `php artisan app:loadtest-seed` | legt Fanclubs `lasttest-1…n` mit Mitgliedern (`lasttest-<f>-<n>@example.test`), je einem Admin mit 2FA und einer veröffentlichten Fahrt an und schreibt angemeldete Sitzungen als CSV (`storage/app/private/loadtest/sessions.csv`, Rechte 600). Optionen: `--fanclubs=2 --members=1000` (insgesamt) `--quota=300 --start-in=10` (Minuten bis Buchungsstart) `--no-waitlist`. Gibt `START_AT=…` je Fanclub aus. |
| `… app:loadtest-seed --sessions-only` | nur neue Sitzungen und CSV (Sitzungen verfallen nach `SESSION_LIFETIME` Minuten ohne Nutzung, Standard 120) |
| `php artisan app:loadtest-report` | Bestellungen je Lasttest-Fahrt und Überbuchungsprüfung (Exit-Code 1 bei Überbuchung) |
| `php artisan app:loadtest-cleanup` | löscht Lasttest-Fanclubs samt Daten, Konten, Sitzungen und die CSV |
| `loadtest/run.sh <skript> [VAR=wert …]` | startet k6 in Docker mit der CSV |
| `baseline.js` | S0 Grundlinie (1 Nutzer, je `ROUNDS` Aufrufe; Buchung muss offen sein: `--start-in=0`) |
| `availability.js` | S1 Freiplatz-Abfrage in Stufen (`LEVELS`, `STAGE_MINUTES`, `INTERVAL`); mit `BOOK_RATE=2` und einer langen Stufe S5 Dauerlast |
| `booking-start.js` | S2 Buchungsstart (`START_AT` Pflicht, `MEMBERS`, `RELOAD`, `BOOK`, `MAX_TICKETS`, `AFTER`); S3 = Testdaten mit `--fanclubs=1`, S4 = `--quota=100` |

Alle drei Befehle verweigern die Ausführung in Produktion (`APP_ENV=production`). Mails an die Testadressen gehen lokal ins Log und dürfen auf Staging nicht verschickt werden: **Vor dem Lasttest** in der Staging-`.env` `MAIL_ALLOWED_DOMAINS=fanclub-ticketing.de` setzen und `artisan config:cache` ausführen, danach wieder leeren (seit 15.12.2026 gibt es dort sonst keine Einschränkung; unzustellbare Mails kosten Kontingent und schaden dem Ruf der Domain). Szenario S6 (Mailweg) ist kein k6-Skript, sondern ein manueller Test mit echten Postfächern.

## Lokal ausprobieren (Sail läuft)

In Ubuntu (WSL) im Projektordner:

```bash
./vendor/bin/sail artisan app:loadtest-seed --fanclubs=2 --members=40 --quota=20 --start-in=1
loadtest/run.sh baseline.js ROUNDS=3
loadtest/run.sh booking-start.js START_AT=<Wert aus der Ausgabe> AFTER=1 INTERVAL=5 BOOK=0.8 BOOK_WINDOW=20
loadtest/run.sh availability.js LEVELS=5,10 STAGE_MINUTES=1 INTERVAL=5
./vendor/bin/sail artisan app:loadtest-report
./vendor/bin/sail artisan app:loadtest-cleanup
```

Lokal spricht k6 den Sail-Container über das Docker-Netz `fanclubs-ticketing_sail` an (`http://laravel.test`). Lokale Werte sagen nichts über den Server aus; sie prüfen nur, dass Skripte und Testdaten funktionieren.

## Gegen Staging (erst nach Freigabe, siehe docs/performance.md → Ablauf)

Vorher: Fragen an den Hoster geklärt, Termin abends unter der Woche, Deploy-Stopp für Staging und Produktion, Fail2Ban-Ausnahme für die Test-IP, Mitschnitt auf dem Server läuft.

1. Testdaten auf dem Server anlegen (als `fct`, Buchungsstart so wählen, dass genug Zeit für Schritt 2 bleibt):
   ```bash
   cd /var/www/vhosts/fanclubs-ticketing.de/staging.fanclubs-ticketing.de/current
   /opt/plesk/php/8.4/bin/php artisan app:loadtest-seed --fanclubs=2 --members=1000 --quota=300 --start-in=20
   ```
2. CSV auf den eigenen Rechner holen (WSL):
   ```bash
   mkdir -p ~/loadtest && scp fct@server.fanclub-ticketing.de:/var/www/vhosts/fanclubs-ticketing.de/staging.fanclubs-ticketing.de/shared/storage/app/private/loadtest/sessions.csv ~/loadtest/
   ```
3. Lauf starten; Basic-Auth-Passwort nur in der Shell setzen (`read -s BASIC_PASS; export BASIC_PASS`), nie in Dateien:
   ```bash
   export BASE_URL=https://staging.fanclub-ticketing.de SESSIONS_CSV=~/loadtest/sessions.csv BASIC_USER=staging
   loadtest/run.sh booking-start.js START_AT=<Wert aus Schritt 1> MEMBERS=1000
   ```
   Optional Kontrolle der Produktion während des Laufs: `CONTROL_URL=https://fanclub-ticketing.de/ CONTROL_USER=vorab` (Passwort ebenfalls per `read -s CONTROL_PASS`).
4. Danach auf dem Server `app:loadtest-report`, Ergebnisse in `docs/performance.md` eintragen, zum Schluss `app:loadtest-cleanup` und `rm ~/loadtest/sessions.csv`.

k6 bricht von selbst ab, wenn mehr als 5 % der Anfragen fehlschlagen oder p95 über 5 s steigt. Zusätzlich jederzeit mit Strg+C abbrechen, wenn die Produktion leidet.
