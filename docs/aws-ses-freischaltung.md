# Amazon SES: Antrag auf Freischaltung („Production access“)

Stand: 23.12.2026, **abgeschickt am 23.12.2026 (Zustimmung des Nutzers), Status „Wird geprüft“**, Antwort bis etwa 27.12.2026. Gilt für das AWS-Konto der CUADRUM, Region Frankfurt, und damit für beide Plattformen. Allgemeines: `~/code/server/MAIL.md`.

## Voraussetzungen

- [x] Domains bestätigt: `fanclub-ticketing.de` und `easyturnier.de` (Mails von AWS, 23.12.2026, „DKIM setup SUCCESS“)
- [x] Postfach für Rückmeldungen (23.12.2026): Beim Versand per SMTP gehen Bounces und Beschwerden an die Adresse aus `MAIL FROM` ([AWS](https://docs.aws.amazon.com/ses/latest/dg/monitor-sending-activity-using-notifications-email.html)), bei uns `noreply@`. `noreply@fanclub-ticketing.de` ist seit 23.12.2026 zusätzliche Adresse am freigegebenen Postfach `support@` (Microsoft 365; der Mailserver nimmt sie an, geprüft ohne Versand). Dort landen auch Antworten an `noreply@`. Für `easyturnier.de` ebenso: freigegebenes Postfach „EasyTurnier Support“ (`support@`) mit `noreply@` als zusätzlicher Adresse, am selben Tag angelegt und geprüft. Vollzugriff und „Senden als“ auf beide Postfächer hat das Konto des Nutzers.
- [x] Begrüßungsmail vom Ausweichweg ausgenommen (23.12.2026), siehe unten

## Formular

Laut [AWS-Doku](https://docs.aws.amazon.com/ses/latest/dg/request-production-access.html); so abgeschickt. Die Konsole hat dieselben Felder, kein Freitextfeld.

| Feld | Eintrag |
| --- | --- |
| Mail type | Transactional |
| Website URL | `https://www.cuadrum.de` (Betreiber). Beide Plattformen sind noch nicht öffentlich, AWS sähe dort nur eine Passwortabfrage. |
| Additional contacts | leer |
| Preferred contact language | English |
| Acknowledgement | bestätigt der Nutzer: Mails nur an Personen, die sie ausdrücklich angefordert haben, und ein Verfahren für Bounces und Beschwerden |

Erste Antwort innerhalb von 96 Stunden, bei Rückfragen länger. Während der Prüfung lassen sich die Angaben nicht ändern.

## Text für ein Freitextfeld oder die Rückfrage von AWS

Nur für eine Rückfrage von AWS. Mengen in eckigen Klammern sind Annahmen, vor der Verwendung vom Nutzer prüfen lassen.

> CUADRUM GmbH (Germany) operates two web platforms: fanclub-ticketing.de, where football fan clubs organise away trips for their members, and easyturnier.de, where sports clubs organise tournaments. Both are in the final phase before launch and still password protected; we can provide access or screenshots on request.
>
> We will use Amazon SES as a backup for our primary email provider, only while that provider is unavailable. We send transactional email only: one-time login codes, booking and registration confirmations, payment requests, payment receipts and status changes. No newsletters, no advertising, no purchased or rented lists.
>
> Recipients are users who registered on one of the platforms or placed a booking or registration there. Every message is triggered by an action of the user or by the processing of their booking.
>
> Expected volume through SES: [below 10,000 messages per month in total, usually close to zero because it is a backup; short peaks of a few hundred login codes within minutes].
>
> Bounce and complaint notifications are forwarded to a mailbox that our team monitors. The account-level suppression list is enabled. We correct or remove addresses that bounce and stop sending to recipients who complain.
>
> Both domains are verified with Easy DKIM and have SPF and DMARC records.

## Offen vor dem Einschalten des Ausweichwegs

- [x] `FanclubAdminAddedMail` („Du bist jetzt Admin“) vom Ausweichweg ausgenommen (23.12.2026), ebenso `FanclubActivatedMail`, wenn der Plattform-Admin den Fanclub selbst anlegt: Beide gehen an Personen ohne eigene Anforderung. Nach einer Zugangsanfrage ist die Freischaltungsmail angefordert und darf den Ausweichweg nutzen.
- [ ] SMTP-Zugang je Umgebung, Rückmeldung mit `bounce@simulator.amazonses.com` testen

## Begrüßungsmail (erledigt 23.12.2026)

Die Begrüßungsmail (`SendMemberWelcomeMails`) geht einmalig an Adressen, die der Fanclub in seine Mitgliederliste einträgt, also an Personen, die sich noch nicht selbst angemeldet haben. Das passt nicht zur Bestätigung im Formular. Sie geht deshalb nie über Amazon, sondern nur über Scaleway (`mail.mailers.fallback.unrequested`). Bei einer Störung wartet sie in der Queue: 30 Versuche, zuletzt alle 6 Stunden, zusammen rund eine Woche. Danach steht sie unter den fehlgeschlagenen Jobs.
