# Umzug des Servernamens auf `server.fanclub-ticketing.de`

Stand: 08.12.2026, durchgeführt. Das Zertifikat hat Plesk nach der Änderung des Hostnamens selbst neu ausgestellt (gültig bis 08.03.2027), Schritt 3 war nicht von Hand nötig. Die Produktions-Secrets sind gesetzt, aber noch durch kein Release erprobt. Anlass: Die alte Domain `fanclubs-ticketing.de` ist gekündigt. Ohne Umzug sind Plesk und Deployments nach der Abschaltung nicht mehr unter ihrem Namen erreichbar, und das Plesk-Zertifikat lässt sich nicht mehr verlängern.

## Vor dem Umzug geprüft (nur lesend)

- DNS: `server.fanclub-ticketing.de` zeigt schon auf 37.218.255.177, keine Hoster-Mail nötig.
- SSH: Unter beiden Namen antwortet derselbe Server mit demselben Host-Schlüssel (ed25519). Deployments lassen sich deshalb vorab und unabhängig von Plesk umstellen.
- Der alte Name steht in `/etc/hostname`, `/etc/hosts`, `/etc/sysconfig/network` und `/etc/postfix/main.cf` (`myhostname`), soweit als `fct` lesbar. In den `.env`-Dateien der App steht er nicht.
- Ein Let's-Encrypt-Zertifikat schützt Plesk und Mailserver, nur für den alten Namen, gültig bis 26.02.2027.
- Plesk ist unter jedem Namen erreichbar, der auf den Server zeigt und nicht für Hosting genutzt wird (Einstellung „Plesk URL anpassen“); sie bleibt unverändert.
- GitHub: je zwei Secrets für Staging und Produktion (`*_SSH_TARGET`, `*_SSH_KNOWN_HOSTS`). Die Pfade (`*_PATH`) bleiben.
- Auf dem Server läuft kein weiteres Projekt.

## Schritte

1. **Deployments:** die vier Secrets auf den neuen Namen setzen, Host-Schlüssel vorher mit dem bekannten vergleichen. Danach Staging-Deployment von Hand starten und prüfen. Die Produktion wird dabei nicht deployt; ihre Secrets prüft erst das nächste Release.
2. **Hostname:** Plesk → Tools & Einstellungen → Servereinstellungen → „Vollständiger Hostname“. Danach Hostname, `/etc/hosts` und Postfix prüfen.
3. **Zertifikat:** Plesk → Tools & Einstellungen → SSL/TLS-Zertifikate → „Let's Encrypt“ für den neuen Namen, für Plesk und Mailserver. Danach warnt der Browser unter der alten Plesk-Adresse; ab dann nur noch `https://server.fanclub-ticketing.de:8443` verwenden (neu anmelden, Lesezeichen und Passwortmanager anpassen).
4. **Antwortzeit-Log:** als root zuerst `/etc/logrotate.d/fct-timing-log` um die Pfade der beiden neuen Domains ergänzen, dann in Plesk bei beiden die Apache-Anweisung für HTTPS eintragen (Muster: alte Domain, Pfad anpassen). `fct-fpm-status` auf die neuen Pools prüfen.
5. **Prüfen:** beide Websites, Weiterleitungen, SSH, Cronjobs, Plesk-Anmeldung, Zertifikate auf 8443, 25 und 465.
6. **Doku:** CLAUDE.md, `produktion.md`, `architektur.md`, `loadtest/README.md`, Kommentare in den Deploy-Workflows, `SERVER.md`.

Die Websites sollten durchgehend erreichbar bleiben; kurze Neustarts von Diensten sind möglich. Nicht während eines Buchungsstarts.

## Rückweg

- Secrets: wieder auf den alten Namen setzen; er funktioniert bis zur Abschaltung der alten Domain.
- Hostname: in Plesk den alten Namen eintragen und das Zertifikat für ihn neu ausstellen.
- Plesk im Notfall: `https://37.218.255.177:8443` (Zertifikatswarnung ist dort normal).

## Offen, gehört nicht zu diesem Umzug

- **Neustart:** Der Server lief seit dem Setzen des heutigen Hostnamens durch (seit 27.11.2026). Ob der Container den Namen bei einem Neustart behält, ist nicht erprobt; nach dem nächsten Neustart prüfen. Erledigt 22.12.2026: Nach dem Herunter- und Hochfahren für einen Snapshot heißt der Server weiter `server.fanclub-ticketing.de` (hostname, /etc/hostname), Plesk-Zertifikat passt.
- **Reverse-DNS:** Die IP löst auf `vm56458.example.com` auf. Das stört nur Mails, die der Server direkt verschickt (Plesk, Cron). In die Sammelmail an den Hoster aufnehmen: PTR auf `server.fanclub-ticketing.de`.
- **Cron-Absender:** `cron@fanclubs-ticketing.de` in der Crontab von `fct`. Vor der Abschaltung der alten Domain ändern, sonst kommen Fehlermeldungen womöglich nicht mehr an.
