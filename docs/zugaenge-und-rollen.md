# Zugänge und Rollen

Wie man sich in welcher Umgebung mit welcher Rolle anmeldet. Keine Passwörter oder Schlüssel in diese Datei schreiben.

## Umgebungen

| | Lokal | Staging | Produktion |
| --- | --- | --- | --- |
| Basis-URL | http://localhost:8000 | https://staging.fanclub-ticketing.de | https://fanclub-ticketing.de (eingerichtet, noch nicht live) |
| Vorgeschalteter Schutz | – | HTTP-Passwort (Plesk), Benutzer `staging` | bis zum Livegang HTTP-Passwort (Plesk), Benutzer `vorab` |
| Mails (inkl. Login-Codes) | Log: `storage/logs/laravel.log` | echter Versand über Scaleway, nur an `@cuadrum.de`/`@gmx.de`/`@gmail.com` | echter Versand über Scaleway an alle Adressen |
| Daten | Testdaten aus `migrate:fresh --seed` | Testdaten, von Hand angelegt | echte Daten; bis zum Livegang nur Tests mit eigenen Adressen, kein Seeder |
| Name in der Authenticator-App | „Fanclubs-Ticketing (local)“ | „Fanclubs-Ticketing (staging)“ | „Fanclubs-Ticketing“ |

Anmeldung immer mit E-Mail-Adresse und 6-stelligem Code per Mail (10 Minuten gültig). Ein Passwort gibt es nicht.
Admins brauchen zusätzlich einen Code aus der Authenticator-App, einmal pro Sitzung, sobald sie den Admin-Bereich öffnen.
Die Anmeldung gilt für die ganze Seite: Zum Rollenwechsel abmelden oder je Rolle ein privates Browserfenster nutzen.

## Rollen

`<basis>` = Basis-URL der Umgebung, `<slug>` = Adresse des Fanclubs (z. B. `test-fanclub`).

| Rolle | Anmelden | Danach | 2FA |
| --- | --- | --- | --- |
| Plattform-Admin | `<basis>/plattform/anmelden` | `<basis>/plattform` (Fanclubs, Anfragen, Freischalten); Support-Team und Support-Sitzungen unter `<basis>/plattform/support` | ja |
| Support | `<basis>/plattform/anmelden` (wird vom Plattform-Admin unter `<basis>/plattform/support` angelegt, nur mit Firmenadresse; Konten des Plattform-Teams sind nie Fanclub-Mitglied, dafür private Adresse nutzen) | `<basis>/plattform/support`: Support-Sitzung mit Anlass starten → Admin-Bereich des Fanclubs für 2 Stunden, dazu die Mitgliederansicht als Vorschau (nur ansehen, nicht buchen); für den Fanclub sichtbar, Aktionen als „Support“ protokolliert | ja |
| Fanclub-Admin | `<basis>/<slug>/anmelden` | Startseite des Fanclubs, Button „Admin-Bereich“ → `<basis>/<slug>/admin` | ja, beim ersten Öffnen des Admin-Bereichs |
| Kassenwart (vom Fanclub-Admin vergeben, auch zusätzlich zur Admin-Rolle) | `<basis>/<slug>/anmelden` | Startseite des Fanclubs, Button „Kasse“ → `<basis>/<slug>/kasse`: Zahlungseingänge je Zahlungsaufforderung vermerken, Bankverbindung lesen | ja, beim ersten Öffnen der Kasse |
| Mitglied (Adresse auf der Mitgliederliste) | `<basis>/<slug>/anmelden` | sofort freigeschaltet als „Mitglied“, sieht die Fahrten | nein |
| Neue Person (Adresse nicht auf der Liste) | `<basis>/<slug>/anmelden` | Name angeben, wartet auf Freigabe durch den Fanclub-Admin (als Mitglied oder Nichtmitglied) | nein |
| Nichtmitglied | `<basis>/<slug>/anmelden` | sieht die Fahrten, bucht erst ab der Freigabe der Restplätze | nein |
| Interessent (neuer Fanclub) | ohne Anmeldung: `<basis>/fanclub-anfragen` | Anfrage geht an die Plattform-Admins; nach Freischaltung wird die Kontaktperson erster Fanclub-Admin | – |

Weitere öffentliche Seiten: `<basis>/impressum`, `<basis>/datenschutz`, `<basis>/<slug>/datenschutz`.

Für alle Angemeldeten: „Menü“ oben rechts zeigt E-Mail-Adresse und Rolle(n) im aktuellen Bereich und führt zu „Über mich“ (`<basis>/konto` bzw. `<basis>/<slug>/konto`: alle Zugänge mit Rollen, 2FA-Status, angemeldete Geräte, „Auf allen anderen Geräten abmelden“), Admin-Bereich/Kasse je nach Rolle, Hilfe (`<basis>/hilfe` bzw. `<basis>/<slug>/hilfe`, auch ohne Anmeldung) und Support (`<basis>/support`, nur angemeldet, nur wenn `SUPPORT_EMAIL` gesetzt ist).

## Konten je Umgebung

### Lokal (Testdaten, nach `sail artisan migrate:fresh --seed`)

| Konto | Rolle |
| --- | --- |
| `plattform@example.test` | Plattform-Admin |
| `support@example.test` | Support |
| `admin@example.test` | Fanclub-Admin `/nordtribuene` |
| `kasse@example.test` | Kassenwart `/nordtribuene` (ohne Admin-Rolle) |
| `vorstand@example.test`, `vip@example.test` | Mitglied mit Vorabbuchung |
| `mitglied@example.test` | Mitglied |
| `gast@example.test` | Nichtmitglied |
| `neu@example.test` | nur auf der Mitgliederliste, erster Login schaltet frei |

Lokale Konten nicht mit dem Handy für 2FA scannen; der Schlüssel ändert sich bei jedem `migrate:fresh`.

### Staging

| Konto | Rolle | Hinweis |
| --- | --- | --- |
| `grossmann@cuadrum.de` | Plattform-Admin | |
| `familiegrossmann4@gmail.com` | Fanclub-Admin `/test-fanclub` (Test-Fanclub Nordkurve) | seit 05.12.2026; ersetzt `grossmann+fanclub@cuadrum.de` (Login-Code kam nicht an, Konto gelöscht). Keine Plus-Adressen verwenden. Kassenwart-Rolle bei Bedarf selbst setzen |

Weitere Testkonten mit Plus-Adressen anlegen (`grossmann+mitglied@…`, `grossmann+gast@…`).
Staging verschickt Mails nur an `@cuadrum.de`, `@gmx.de` und `@gmail.com` (`MAIL_ALLOWED_DOMAINS`); Mails an andere Adressen werden nicht verschickt (Hinweis im Log). Testkonten deshalb nur mit diesen Domains anlegen.

### Produktion

| Konto | Rolle | Hinweis |
| --- | --- | --- |
| `grossmann@cuadrum.de` | Plattform-Admin | angelegt per `php artisan app:platform-admin` |

Keine Mail-Einschränkung: Mails gehen an jede Adresse. Bis zum Livegang nur mit Adressen testen, die dir oder den Fanclubs gehören.
Deploy nur manuell: GitHub → Actions → „Deploy production“ → „Run workflow“ (nur Commits auf `main` mit grünen Tests, die schon auf Staging liefen; vorher Staging-Checkliste in `docs/produktion.md` abarbeiten und das Häkchen setzen).

## Hilfe bei Problemen

- **2FA-App verloren:** Fanclub-Admins setzt der Plattform-Admin in der Fanclub-Detailseite zurück. Support-Benutzer und andere Plattform-Admins unter `<basis>/plattform/support` (Support-Team → „2FA zurücksetzen“). Die eigene 2FA setzt ein anderer Plattform-Admin zurück; ohne zweiten Admin per Konsole: `php artisan app:reset-two-factor <email>`.
- **Plattform-Admin im Admin-Bereich eines Fanclubs:** nur über eine Support-Sitzung (`<basis>/plattform/support`), nicht dauerhaft.
- **Code „ungültig“ (2FA):** richtigen Eintrag in der Authenticator-App wählen; jeder Code gilt nur einmal, ggf. auf den nächsten warten.
- **Keine Mail auf Staging:** Spam-Ordner prüfen; Empfänger muss auf `@cuadrum.de`, `@gmx.de` oder `@gmail.com` enden. Versandprotokoll in der Scaleway-Konsole unter Transactional Email → `fanclub-ticketing.de` → „Email activity“, Fehler in `shared/storage/logs/laravel-<Datum>.log` im Staging-Verzeichnis.
- Konsole auf dem Server: als `fct` per SSH, PHP mit `/opt/plesk/php/8.4/bin/php`, im Verzeichnis `…/staging.fanclubs-ticketing.de/current` bzw. für Produktion `…/httpdocs/current`.
- Datenbank mit HeidiSQL o. Ä.: nur per SSH-Tunnel als `fct` (Port 3306 ist von außen zu), dann `127.0.0.1:3306` mit dem DB-Benutzer aus der Server-`.env`. In Produktion möglichst nur lesen.
