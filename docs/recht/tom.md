# Technische und organisatorische Maßnahmen (TOM) nach Art. 32 DSGVO

**Entwurf, Stand 15.12.2026 – rechtlich und fachlich noch nicht geprüft.** Grundlage: tatsächlicher Stand von Anwendung und Server (`docs/architektur.md`, `SERVER.md`). Anlage 2 zum Auftragsverarbeitungsvertrag (`docs/recht/avv-vorlage.md`). Platzhalter in `[eckigen Klammern]`.

Auftragsverarbeiter: CUADRUM GmbH, Simonsgasse 7, 96489 Niederfüllbach
Verarbeitung: Betrieb der Plattform Fanclub-Ticketing (`fanclub-ticketing.de`)

## 1. Vertraulichkeit (Art. 32 Abs. 1 lit. b)

### 1.1 Zutrittskontrolle (physisch)
- Die Plattform läuft ausschließlich auf einem angemieteten virtuellen Server der Webspace-Verkauf.de ISP e.K. (Grub am Forst) in Deutschland. Physischer Zutritt, Strom, Brandschutz und Hardware liegen beim Hoster; Maßnahmen gemäß dessen TOM (Anhang 2 zu seinem AVV, Version 1.0: u. a. Alarmanlage, dokumentierte Schlüsselvergabe, Besucherprotokoll, Videoüberwachung, USV und Rauchmelder in Serverräumen, Datenträgervernichtung nach DIN 66399, Mitarbeiterzugang nur per VPN).
- Offene Frage an den Hoster: In welchem Rechenzentrum steht der Server, und gibt es eine Zertifizierung (z. B. ISO 27001)? Die TOM des Hosters beschreiben vor allem Büro und eigene Serverräume. `[nachfragen]`
- CUADRUM betreibt keine eigenen Server-Räume. Arbeitsplätze: `[Büro mit Schließsystem / Homeoffice-Regelung beschreiben]`.

### 1.2 Zugangskontrolle (Systeme)
- **Plattform:** Anmeldung ohne Passwörter per Einmalcode an die hinterlegte E-Mail-Adresse (6 Ziffern, 10 Minuten gültig, nur als Prüfwert gespeichert, höchstens 5 Versuche, Begrenzung der Anfragen je Adresse (auch pro Tag) und IP; Code-Mails an noch unbekannte Adressen zusätzlich je Fanclub und insgesamt stündlich begrenzt, damit der Mailversand nicht missbraucht werden kann).
- **Admins** (Fanclub und Plattform) zusätzlich mit Zwei-Faktor-Anmeldung (TOTP), einmal je Sitzung; der TOTP-Schlüssel wird verschlüsselt gespeichert. Fehlversuche sind je Minute und je Stunde begrenzt; bei gehäuften Fehlversuchen bekommt die Person eine Warn-Mail (Hinweis auf ein möglicherweise übernommenes Postfach).
- „Gerät merken“ höchstens 30 Tage; Sitzungs-Cookies nur über HTTPS.
- **Server:** SSH ausschließlich per Schlüssel (kein Passwort-Login), je Person/Zweck eigener Schlüssel (Entwickler, Deploy Staging, Deploy Produktion); Fail2Ban sperrt wiederholte Fehlversuche; Server-Verwaltung (Plesk) mit Mehr-Faktor-Anmeldung.
- Bis zum Produktivstart zusätzlich HTTP-Passwortschutz vor der gesamten Produktionsumgebung.

### 1.3 Zugriffskontrolle (Berechtigungen)
- Rollen: Mitglied, Fanclub-Admin, Plattform-Admin; Admin-Bereiche nur mit passender Rolle und Zwei-Faktor-Anmeldung.
- **Mandantentrennung:** Jeder Datensatz eines Fanclubs trägt dessen Kennung; die Anwendung erzwingt die Trennung bei jeder Datenbankabfrage zentral. Fehlt der Fanclub-Kontext, wird die Abfrage verweigert („fail closed“). Automatisierte Tests prüfen die Trennung.
- Datenbank nur lokal auf dem Server erreichbar (kein Zugriff aus dem Internet); je Umgebung eigener Datenbank-Benutzer mit Rechten nur auf die eigene Datenbank.
- Zugangsdaten (Datenbank, Mailversand, Anwendungsschlüssel) nur in einer Konfigurationsdatei auf dem Server (Rechte nur für den Systembenutzer), nie im Quellcode-Repository.
- **Support-Zugriff** von CUADRUM auf den Admin-Bereich eines Fanclubs nur über eine Support-Sitzung: benannte Personen (Plattform-Admin oder vom Plattform-Admin eingerichtete Support-Benutzer, jeweils mit Zwei-Faktor-Anmeldung), Anlass als Pflichtangabe, zeitlich begrenzt (Standard 2 Stunden), an einen Fanclub gebunden. Start, Ende und jede Aktion werden protokolliert und als Support gekennzeichnet; der Fanclub sieht die Sitzungen mit Name und Anlass im Admin-Bereich. Konten des Plattform-Teams sind Firmenkonten und können nicht Mitglied oder Admin eines Fanclubs sein (keine Doppelrolle, technisch erzwungen). Keine vorherige Freigabe durch den Fanclub (Support muss bei Störungen sofort handeln können), dafür vollständige Transparenz. Kein Anmelden als Mitglied; die Mitgliederansicht ist in der Sitzung nur als Vorschau ohne Schreibrechte sichtbar. Die Bankverbindung des Fanclubs ist in Support-Sitzungen nur lesbar.
- **Bankverbindung:** Jede Änderung wird protokolliert (IBAN im Protokoll nur maskiert) und sofort per E-Mail an alle Admins des Fanclubs (auch an die Person, die geändert hat) und an seine Kontaktadressen gemeldet, mit maskierter alter und neuer IBAN. So fällt eine Änderung über ein übernommenes Konto oder eine gestohlene Sitzung auf.
- Direkter Datenbankzugriff durch CUADRUM nur für Betrieb und Fehleranalyse, per SSH-Tunnel; Änderungen an Daten grundsätzlich über die Anwendung (damit protokolliert).

### 1.4 Trennungskontrolle
- Logische Trennung der Fanclubs (siehe 1.3).
- Getrennte Umgebungen: Entwicklung (lokal, nur Testdaten), Staging (nur Testdaten, Tests nur mit eigenen Adressen), Produktion (echte Daten); getrennte Datenbanken und Zugangsdaten.
- Bekannte Einschränkung: Staging und Produktion laufen unter demselben Systembenutzer. Deshalb werden auch auf Staging nur geprüfte Versionen bereitgestellt (Stand von `main` mit erfolgreichen Tests). `[Bewerten / vor weiteren Kunden trennen]`

### 1.5 Pseudonymisierung und Datenminimierung
- Es werden nur erforderliche Daten erhoben: keine Geburtsdaten, Anschriften, Ermäßigungsgründe, Gesundheits- oder Bankdaten der Mitglieder.
- Ticket- und Bestelldaten werden nach Ablauf der vom Fanclub eingestellten Frist (Standard 3 Monate nach dem Spiel) automatisch anonymisiert; Bestellnummern und Beträge bleiben.

## 2. Integrität (Art. 32 Abs. 1 lit. b)

### 2.1 Weitergabekontrolle
- Alle Verbindungen zur Plattform nur verschlüsselt (HTTPS mit TLS, Zertifikat Let's Encrypt; HTTP wird umgeleitet; in der Produktion zusätzlich HSTS, damit Browser die Seite nur noch verschlüsselt aufrufen).
- Sicherheits-Header im Browser: Die Seiten dürfen nicht in fremde Seiten eingebettet werden (Schutz vor untergeschobenen Klicks), keine Weitergabe der aufgerufenen Adresse an fremde Seiten, kein Zugriff auf Kamera, Mikrofon oder Standort.
- Mailversand über Scaleway Transactional Email (Paris) per SMTP mit TLS, Zugang über eigene IAM-Anwendung nur mit Versandrecht, ohne Öffnungs- und Klick-Tracking; Absender-Domain mit SPF, DKIM und DMARC abgesichert. Fällt Scaleway aus, übernimmt Amazon SES (Frankfurt) die Mails für jeweils 2 Minuten, danach wird Scaleway erneut versucht: SMTP nur mit TLS, Zugang über eigenen IAM-Benutzer je Umgebung nur mit Versandrecht, DKIM-Signatur der Absender-Domain, ohne Öffnungs- und Klick-Tracking; jede Umschaltung wird protokolliert `[gilt ab Aktivierung des Ersatzwegs]`.
- Postfächer `support@` und `info@` in Microsoft 365 der CUADRUM (Unterauftragsverarbeiter, AVV Anlage 3): freigegebene Postfächer ohne eigene Anmeldung, Zugriff nur für benannte Personen `[Personen und Mehr-Faktor-Anmeldung der Konten dokumentieren]`; Domain mit SPF, DKIM und DMARC. Supportanfragen aus dem Formular nur von angemeldeten Nutzern, höchstens 5 je Stunde und Konto, ohne Speicherung in der Plattform.
- Übertragungen auf den Server (Deploy) nur per SSH.
- Exporte (CSV für Verein, Busliste) nur für Fanclub-Admins, mit Schutz gegen Formel-Einschleusung.

### 2.2 Eingabekontrolle
- Änderungsprotokoll (Audit-Log) für Admin-Aktionen und Änderungen an Bestellungen mit Zeitpunkt und handelnder Person.
- Bestellungen sind nach dem Absenden schreibgeschützt; Änderungen (z. B. Ticket-E-Mail) werden protokolliert und für Admins markiert.

## 3. Verfügbarkeit und Belastbarkeit (Art. 32 Abs. 1 lit. b und c)

- **Sicherungen:**
  - Hoster: tägliche Sicherung des gesamten Servers, zusätzlich Snapshots bei Bedarf (z. B. vor Updates).
  - Plesk: tägliche inkrementelle, wöchentlich vollständige Sicherung von Konfiguration, Dateien und Datenbanken; 4 vollständige Sicherungen; Benachrichtigung bei Fehlern.
  - Vor jeder Datenbank-Änderung durch ein Update: automatischer Dump der Datenbank (höchstens 5, täglich gelöscht nach 30 Tagen).
  - Offen: zusätzliche Kopie außerhalb des Servers bei einem anderen Anbieter, verschlüsselt. `[Ziel festlegen]`
- **Updates:** Bereitstellung neuer Versionen nur nach erfolgreichen automatisierten Tests; Produktion nur manuell; Umschaltung atomar mit Rückweg auf die vorherige Version.
- Schutz vor Überlast und Missbrauch: Begrenzung der Anmeldeversuche; Sperren auf Datenbankebene verhindern Überbuchung bei gleichzeitigen Buchungen.
- Server-Software (Betriebssystem, Plesk, PHP, Datenbank) wird aktuell gehalten; Datenbank MariaDB 11.8 LTS. `[Update-Rhythmus festlegen]`
- `[Externe Überwachung der Erreichbarkeit – geplant]`

## 4. Wiederherstellung (Art. 32 Abs. 1 lit. c)
- Wiederherstellung aus Plesk-Sicherung, Datenbank-Dump oder Snapshot des Hosters.
- `[Rücksicherung testen und Datum hier eintragen]`

## 5. Verfahren zur regelmäßigen Überprüfung (Art. 32 Abs. 1 lit. d)
- Automatisierte Tests bei jeder Änderung (u. a. Buchungsregeln, Mandantentrennung, Kontrast/Barrierefreiheit der Farbschemata).
- Überprüfung dieser TOM mindestens jährlich und bei wesentlichen Änderungen der Architektur. `[Verantwortlich: …]`
- Löschfristen werden täglich automatisch angewendet (abgelehnte Registrierungen 30 Tage, unbearbeitete Fanclub-Anfragen 90 Tage, Einmalcodes 90 Tage, personenbezogene Details im Änderungsprotokoll 90 Tage, Protokolleinträge 1 Jahr, technische Logs 14 Tage).
- Vertragsende: Der Plattform-Admin löscht einen gesperrten Fanclub mit allen Daten (Fahrten, Bestellungen, Zahlungsaufforderungen, Mitgliedschaften, Mitgliederliste, Support-Sitzungen, Änderungsprotokoll) und den Konten, die danach keinem Fanclub mehr angehören; Bestätigung durch Eintippen des Namens, Nachweis im Plattform-Protokoll ohne personenbezogene Daten. Sicherungen laufen regulär aus (AVV § 6 Abs. 3).

## 6. Auftragskontrolle und Organisation
- Unterauftragsverarbeiter nur mit Vertrag nach Art. 28 DSGVO (Liste: Anlage 3 zum AVV).
- Verarbeitung nur auf dokumentierte Weisung des Fanclubs (Funktionen der Plattform, Einstellungen des Fanclubs).
- Mitarbeitende mit Zugriff sind auf Vertraulichkeit verpflichtet. `[Verpflichtungserklärungen ablegen]`
- **Datenpannen:** Erkennung über Server- und Anwendungsprotokolle, Fehler-Benachrichtigungen; Meldung an betroffene Fanclubs unverzüglich (Ziel: innerhalb von 24 Stunden nach Kenntnis) mit den Angaben nach Art. 33 Abs. 3 DSGVO. `[Ablauf und Ansprechpartner festlegen]`

## Bekannte Lücken (vor dem Produktivstart bewerten)
- Inhalte der Plesk-Sicherungen und die Datenbank liegen unverschlüsselt auf dem Server (Verschlüsselung nur der Passwörter in den Sicherungen).
- Keine Sicherung außerhalb des Servers.
- Für die Postfächer `support@` und `info@` ist keine Löschfrist festgelegt und keine automatische Löschung eingerichtet.
- Gemeinsamer Systembenutzer für Staging und Produktion. Die Deploy-Prüfung (nur `main` mit grünen Tests) schützt vor Versehen, nicht vor jemandem mit Schreibrechten im Repository; die Deploy-Schlüssel stehen als Repository-Secrets jedem Branch zur Verfügung.
- OpenVZ-Container: gemeinsamer Kernel mit anderen Kunden des Hosters.
- Löschkonzept und Sicherungen: Die Datenbank-Dumps vor Updates (`shared/backups`) werden seit 03.12.2026 täglich nach 30 Tagen gelöscht (`app:apply-retention`), auch der neueste; sie überdauern die Anonymisierungsfrist also nicht mehr. Die Plesk-Sicherungen enthalten Daten bis zu ca. 5 Wochen über ihre Löschung hinaus (in der Datenschutzerklärung erwähnen).
