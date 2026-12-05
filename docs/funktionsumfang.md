# Funktionsumfang

Stand: 05.12.2026 (Produktion `1de3bca`). Beschreibt, was die Plattform heute kann, gegliedert nach Rollen. Technische Details stehen in `CLAUDE.md` und `docs/architektur.md`, Anleitungen für Nutzer in der Online-Hilfe (`/hilfe`), Geplantes in `docs/offene-punkte.md`.

Wird nur auf Aufforderung aktualisiert; neuere Funktionen können fehlen (Abgleich mit `git log` seit dem Stand oben).

## Rollen im Überblick

| Rolle | Ebene | Zugang | Zwei-Faktor |
| --- | --- | --- | --- |
| Plattform-Admin | Plattform (CUADRUM) | `/plattform`, nur per Konsole vergeben | Pflicht |
| Support | Plattform (CUADRUM) | `/plattform/support`, in Fanclubs nur über Support-Sitzung | Pflicht |
| Fanclub-Admin (FCA) | Fanclub | `/{slug}/admin` | Pflicht |
| Kassenwart | Fanclub, Zusatzrolle | `/{slug}/kasse` | Pflicht |
| Mitglied | Fanclub | `/{slug}` | – |
| Vorstand / VIP | Fanclub, Vorabberechtigung eines Mitglieds | `/{slug}` | – |
| Nichtmitglied | Fanclub, Zugang ohne Vereinsmitgliedschaft | `/{slug}` | – |

- Ein Konto je E-Mail-Adresse, Zugang je Fanclub (Mitgliedschaft mit Status wartet/aktiv/abgelehnt/gesperrt). Eine Person kann in mehreren Fanclubs sein, mit unterschiedlichen Rollen.
- FCA und Kassenwart sind unabhängig: Ein Admin ist nicht automatisch Kassenwart, ein Kassenwart ohne Admin-Rolle kommt nicht in den Admin-Bereich.
- Plattform-Konten (Admin, Support) sind Firmenadressen und nie Mitglied oder FCA eines Fanclubs (technisch erzwungen).

---

## Für alle

### Anmeldung und Konto
- Anmeldung ohne Passwort: E-Mail-Adresse eingeben, 6-stelligen Code aus der Mail eingeben (10 Minuten gültig, 5 Versuche).
- „Gerät 30 Tage merken“ (vorausgewählt).
- Zwei-Faktor-Anmeldung (Authenticator-App, TOTP) für Admins, Kassenwarte, Plattform-Admins und Support, einmal je Sitzung; Einrichtung per QR-Code oder Schlüssel.
- Schutz: Code-Mails begrenzt je Adresse und IP, an unbekannte Adressen zusätzlich still begrenzt; Mitglieder am Buchungsstart sind nie betroffen. Bei 10 falschen Zwei-Faktor-Codes in einer Stunde Warn-Mail an den Kontoinhaber.
- **Menü** oben rechts: Name, E-Mail, Rollen im aktuellen Bereich, laufende Support-Sitzung; Einträge je nach Rolle (Über mich, Admin-Bereich, Kasse, Plattform, Support-Sitzungen, Hilfe, Support, Abmelden).
- **Über mich** (`/konto`): alle Zugänge mit Rollen in allen Fanclubs, Zwei-Faktor-Status, angemeldete Geräte (grob nach Browser/Gerät), „Auf allen anderen Geräten abmelden“ (auch gemerkte Geräte brauchen danach einen neuen Code).
- **Hilfe** (`/hilfe`, `/{slug}/hilfe`, öffentlich): Abschnitte Anmelden, Mitglieder, Nichtmitglieder, Kassenwarte, Fanclub-Admins; die zur eigenen Rolle passenden sind aufgeklappt.
- **Support-Formular** (`/support`, nur angemeldet): Nachricht an den Plattform-Support (heute `info@cuadrum.de`), Antwort geht an den Absender, nichts wird gespeichert, 5 Anfragen pro Stunde.

### Öffentliche Seiten
- Startseite der Plattform, Impressum, Datenschutzerklärung der Plattform und je Fanclub (`/{slug}/datenschutz`, Fanclub als Verantwortlicher).
- **Fanclub-Anfrage** (`/fanclub-anfragen`): Name, gewünschte Adresse, Kontaktperson, Nachricht; geht an die Plattform-Admins.
- Fanclub-Startseite mit Farbschema und Logo des Fanclubs.

---

## Plattform-Admin

### Fanclubs verwalten (`/plattform`)
- Liste aller Fanclubs mit Status (angefragt/aktiv/gesperrt), Anzahl Zugänge, Tarif und Vertragsende.
- **Anfragen**: freischalten (Fanclub startet als Demo, Mail an die Kontaktperson) oder ablehnen mit optionalem Absagegrund (Mail an die Kontaktperson, Anfrage wird gelöscht). Unbearbeitete Anfragen werden nach 90 Tagen automatisch gelöscht; das Löschdatum steht an der Anfrage.
- **Fanclub anlegen** direkt mit erstem Admin (bestehendes Konto oder neues).
- **Sperren / Entsperren**: Gesperrte Fanclubs sind für Mitglieder und Admins nicht erreichbar, Daten bleiben.
- **Detailseite** je Fanclub: Tarif mit Belegung („X von Y Zugängen belegt“), Vertragsende, aktive und wartende Mitglieder, Fahrten, Admins mit Zwei-Faktor-Status und letzter Anmeldung, Nutzung je Spielmonat (Fahrten, Bestellungen, Tickets, bezahlt; letzte 12 und nächste 3 Monate), Protokoll der Plattform-Aktionen.
- **Bearbeiten**:
  - Name und Adresse (Slug). Bei Adresswechsel leiten alte Links dauerhaft (301) weiter, die alte Adresse bleibt für den Fanclub reserviert.
  - **Tarif**: Demo (30 Tage), Basis, kostenfrei; Premium erst mit Banking-Anbindung (nicht wählbar).
  - **Größe**: 200, 500, 2.000 oder individuell (Zahl) = Obergrenze der Zugänge (aktiv und wartend, inkl. Admins und Nichtmitglieder).
  - Vertragsende (bei Demo ohne Datum automatisch heute + 30 Tage).
  - Farbschema (10 Schemata, Live-Vorschau) und Logo (PNG/JPG bis 1 MB, Bestätigung der Rechte).
- **Admins des Fanclubs**: hinzufügen (bestehendes oder neues Konto, mit Info-Mail), Admin-Rechte entziehen (nie den letzten), Zwei-Faktor zurücksetzen.
- **Fanclub löschen** (Vertragsende): nur gesperrte Fanclubs, Bestätigung durch Eintippen des Namens; löscht alle Fanclub-Daten, Protokoll, Logo und Konten ohne weitere Mitgliedschaft. Nachweis im Plattform-Protokoll ohne Personendaten.

### Benachrichtigungen an Plattform-Admins
- Neue Fanclub-Anfrage.
- Belegung eines Fanclubs bei 90 % und 100 % der Größe.
- Demo endet in 7 Tagen und Demo abgelaufen (täglich 08:00 geprüft). Gesperrt wird nicht automatisch, sondern von Hand.

### Support-Team (`/plattform/support`)
- Support-Benutzer anlegen und entfernen, deren Zwei-Faktor zurücksetzen; auch die anderer Plattform-Admins (nie die eigene, Notfall per Konsole).

## Support (Plattform-Admins und Support-Benutzer)
- **Support-Sitzung** starten: Fanclub wählen, Anlass angeben, zeitlich begrenzt (Standard 120 Minuten), eine aktive Sitzung je Person, endet auch beim Abmelden.
- In der Sitzung: Admin-Bereich des Fanclubs wie ein FCA, mit Ausnahmen: Bankverbindung nur lesend, Zahlungen nie vermerkbar.
- Mitgliederansicht als schreibgeschützte Vorschau (wie ein aktives Mitglied ohne Vorabberechtigung); kein Anmelden als Mitglied.
- Transparenz: Der Fanclub sieht alle Support-Zugriffe im Admin-Dashboard, Aktionen sind im Änderungsprotokoll als „Support“ gekennzeichnet.

---

## Fanclub-Admin (FCA)

### Dashboard (`/{slug}/admin`)
- Kommende Fahrten, offene Registrierungen, aktive Mitglieder, Anzahl Admins (Hinweis bei nur einem Admin).
- **Tarif**: Tarifname und Größe, bei Demo das Enddatum (hervorgehoben ab 7 Tage vorher), Belegungsbalken „X von Y“, Hinweis, wenn neue Registrierungen gesperrt sind.
- Liste der Support-Zugriffe mit Anlass und Zeitraum.

### Mitglieder und Zugänge
- **Offene Registrierungen** (Mail an die aktiven Admins bei jeder neuen) freigeben „als Mitglied“ oder „als Nichtmitglied“ (Mail an die Person) oder ablehnen (ohne Mail).
- **Konten mit Zugang**: je Zugang Kästchen Admin und Kassenwart, „Mitglied“ Ja/Nein, Vorabberechtigung (keine/Vorstand/VIP), Zugang sperren oder wieder freigeben. Eigene Admin-Rolle nicht änderbar, eigenes Kassenwart-Kästchen schon.
- Wieder-Freigabe gesperrter Zugänge nur, wenn die Größe des Tarifs nicht erreicht ist.
- **Mitgliederliste** (Abgleich): Vorname, Nachname, optional E-Mail; Import als CSV aus Excel (auch Windows-1252) oder eingefügt, einzeln hinzufügen und löschen.
  - Wer sich mit einer gelisteten E-Mail-Adresse anmeldet, ist ohne Freigabe als Mitglied freigeschaltet (gesperrte und abgelehnte bleiben es).
  - Begrüßungsmail an gelistete Adressen, einmal je Adresse.
  - Namen dienen dem automatischen Abgleich der Mitglieder-Tickets (Treffer/ähnlich/kein Treffer).
- Mails bei Belegung 90 % und 100 % der Zugänge.

### Fahrten
- Anlegen, bearbeiten, löschen; Status Entwurf (unsichtbar) oder veröffentlicht. Fahrten erscheinen für Mitglieder bis zum Spieltag.
- **Spiel**: Gegner, Spielort (Heim zuerst, Auswärts), Datum, Anstoß (optional „noch offen“), Treffpunkt/Abfahrt.
- **Ticketkategorien** (z. B. Sitz, Steh, Ermäßigt) mit Anzahl und Ticketpreis, Reihenfolge änderbar.
- **Bus**: Busplätze gesamt und Buspreis; jedes Ticket enthält einen Busplatz, Busplätze über die Ticketzahl hinaus sind als „Nur Bus“ buchbar.
- **Aufpreis für Nichtmitglieder** je Ticket und Nur-Bus-Platz (Vorgabe aus den Einstellungen).
- **Vergabemodus**: festes Kontingent (wer zuerst bestellt), festes Kontingent mit Warteliste (automatisches Nachrücken) oder ohne Kontingent (Ticketanfragen, der FCA teilt zu). Warteliste nur abschaltbar, wenn niemand darauf steht.
- **Buchungstermine**, je als festes Datum oder „X Tage vor dem Spiel um HH:MM“ (wird bei neuem Spieldatum neu berechnet):
  - Vorabbuchung ab (Vorstand/VIP) mit Vorab-Limit (Tickets je Person, Standard 1)
  - Buchungsstart Mitglieder
  - Freigabe für Nichtmitglieder, alternativ nur manuell per Knopf „Jetzt für Nichtmitglieder freigeben“
  - Buchungsschluss (Pflicht, spätestens Anstoß)

### Bestellungen je Fahrt
- Belegung je Kategorie und Bus, offene Aufgaben als Filter (zu prüfen, Zahlung offen, Abgabe beantragt), Suche.
- Je Bestellung: Abgleich mit der Mitgliederliste, Prüfstatus (zu prüfen/gültig), Zahlstatus (offen/teilweise/bezahlt/überfällig), Positionen mit Status, geänderte Ticket-E-Mails markiert.
- Je Position: „Mitglied ja/nein“ korrigieren (Preis wird neu berechnet, nur vor der Zahlungsaufforderung); Zuteilen, Nachrücken, auf Warteliste, Ablehnen; Wartegruppen nur ganz nachrücken oder nach Rücksprache auflösen; Abgabe bestätigen oder ablehnen.
- **Massenaktionen** (unpassende Bestellungen werden übersprungen):
  - Als gültig markieren
  - Zahlungsaufforderung senden mit Frist (Vorschlag „X Tage vor dem Spiel“), Mail mit Betrag, Bankverbindung, Verwendungszweck (Bestellnummer, bei Nachbuchung `-2`, `-3`) und GiroCode
  - Als bezahlt markieren (nur mit Kassenwart-Rolle)
  - Als zugewiesen markieren
  - Abgabe bestätigen
  - Absage senden (offene Anfragen und Warteliste ablehnen, Text änderbar)
  - Mail an Besteller (freier Text)
- **Exporte** (CSV für Excel): Liste für den Verein (Vorname;Nachname;E-Mail;Kategorie, bezahlte oder alle Plätze) und Busliste.
- **Änderungsprotokoll** aller Aktionen, Support-Aktionen gekennzeichnet.

### Einstellungen
- Vorgaben für neue Fahrten: Ticketkategorien, Buchungstermine, Aufpreis für Nichtmitglieder.
- **Bankverbindung** (Kontoinhaber, IBAN, BIC) und Zahlungsfrist („X Tage vor dem Spiel“, Standard 3). Jede Änderung geht sofort per Mail an alle aktiven Admins, die Kontaktadresse und die Datenschutz-Adresse (IBAN maskiert); Hinweis, wenn es nur einen Admin gibt.
- **Datenschutz**: Angaben zum Fanclub als Verantwortlichem für die Datenschutzerklärung; Anonymisierung der Ticketdaten N Monate nach dem Spiel (Standard 3).
- **Darstellung**: Farbschema (Live-Vorschau) und Logo (hochladen mit Bestätigung der Rechte, entfernen).

---

## Kassenwart (Zusatzrolle)

- Vergeben vom FCA per Kästchen „Kassenwart“; auch Admins haben sie nur mit diesem Kästchen. Zwei-Faktor Pflicht.
- **Kasse** (`/{slug}/kasse`): Fahrten mit offenen Zahlungsaufforderungen, Bankverbindung nur lesend.
- Je Fahrt Filter „Offen“/„Alle“; je Zahlungsaufforderung ein Euro-Symbol (grau = offen, grün = bezahlt).
- **Zahlungseingang vermerken** je Zahlungsaufforderung (Verwendungszweck mit dem Kontoauszug abgleichen); der Besteller bekommt eine Zahlungsbestätigung.
- **Rücknahme** eines Eingangs, solange keine Position zugewiesen ist (protokolliert).
- Ist der Kassenwart auch FCA: zusätzlich Massenaktion „Als bezahlt markieren“ und klickbares Euro-Symbol in der Admin-Bestellübersicht.
- Nicht möglich: Zahlungsaufforderungen senden, Bankverbindung ändern, andere Bestellaktionen (bleiben beim FCA).

---

## Mitglied

### Zugang
- Registrierung über die Fanclub-Seite (Vor- und Nachname), Freigabe durch den FCA; mit gelisteter E-Mail-Adresse sofort freigeschaltet.
- Ist die Größe des Fanclub-Tarifs erreicht, ist keine neue Registrierung möglich (Hinweis, sich an den Vorstand zu wenden).

### Fahrten und Buchung
- „Kommende Fahrten“ mit Phase: angekündigt (Countdown), Vorabbuchung, Mitgliederphase, offen für Nichtmitglieder, geschlossen. Startzeiten werden serverseitig geprüft.
- In der Mitgliederphase nur Tickets für Mitglieder; ab der Freigabe auch für Nichtmitglieder (mit Aufpreis).
- Je Ticket: Vorname, Nachname, Kategorie, E-Mail für das digitale Ticket, Mitglied ja/nein. Je Nur-Bus-Platz: Vor- und Nachname. Optional Kontakt (E-Mail/Telefon) für Rückfragen.
- Höchstens 10 Tickets und 10 Nur-Bus-Plätze je Fahrt, mehr nur über den FCA.
- Freie Plätze werden im offenen Formular alle 15 Sekunden aktualisiert; belegt wird erst beim Absenden.
- Bei Warteliste ab 2 Tickets: „alle zusammen auf die Warteliste“ oder „freie vormerken, Rest Warteliste“.
- Ohne Kontingent: Ticketanfrage, Zu- oder Absage folgt per Mail.

### Nach der Bestellung
- Bestellung ist schreibgeschützt (keine Stornierung). Bestellnummer `JJJJ-NNNN`.
- Status je Position: vorgemerkt, Anfrage notiert, Warteliste, zugeteilt, Zahlung offen, bezahlt, Ticket zugewiesen, abgelehnt, Abgabe beantragt, abgegeben, zurückgezogen.
- Zahlungsaufforderung per Mail und auf der Fahrtseite mit Betrag, Frist, Bankverbindung, Verwendungszweck und GiroCode; Zahlung direkt an den Fanclub.
- **Nachbuchen** (eigene Zahlungsaufforderung), **E-Mail für das Ticket ändern** bis zur Zuweisung (für den FCA markiert), **Anfrage/Warteliste zurückziehen** (sofort), **Ticket wieder abgeben** (Antrag, der FCA bestätigt; Erstattung außerhalb der Plattform).
- Mails: Freischaltung des Zugangs, Bestellbestätigung, Nachrücken von der Warteliste, Zahlungsaufforderung, Zahlungsbestätigung, Absage (Massenaktion) und freie Nachrichten des FCA. Keine eigene Mail bei Einzel-Zuteilung, Ablehnung einzelner Positionen oder bestätigter Abgabe (Status steht auf der Fahrtseite).

## Vorstand / VIP (Vorabberechtigung)
- Vom FCA je Mitglied gesetzt (keine/Vorstand/VIP; fachlich gleich behandelt).
- Buchen in der **Vorabbuchung** vor allen anderen, nur Mitglieder-Tickets, höchstens das Vorab-Limit der Fahrt (Standard 1 = eigenes Ticket). Vorab-Tickets sind auch bei Vergabe ohne Kontingent fest.
- Danach wie alle Mitglieder. Mitglieder ohne Vorabberechtigung sehen die Vorabphase nicht.

## Nichtmitglied
- Zugang wie ein Mitglied, freigegeben „als Nichtmitglied“.
- Buchen erst ab der Freigabe für Nichtmitglieder (fester Termin mit Countdown oder manuell durch den FCA), für beliebige Personen, mit Aufpreis je Ticket und Nur-Bus-Platz.
- Sonst alles wie bei Mitgliedern.

---

## Automatisch im Hintergrund
- Nachrücken von der Warteliste bei Abgabe, mehr Kontingent und vor jeder Neubuchung.
- Löschfristen: abgelehnte Registrierungen 30 Tage, unbearbeitete Fanclub-Anfragen 90 Tage, Login-Codes 90 Tage, Änderungsprotokoll 1 Jahr (Personendaten darin nach 90 Tagen entfernt), Ticketdaten N Monate nach dem Spiel anonymisiert, technische Logs 14 Tage, Deploy-Sicherungen 30 Tage.
- Tägliche Prüfung der Demo-Tarife (Mail an Plattform-Admins).

## Noch nicht vorhanden (Auswahl)
- Premium-Tarif und Banking-Anbindung (Kontoauszug-Import, automatischer Abgleich), Funktionssperren je Tarif, Abrechnung.
- Änderung der eigenen E-Mail-Adresse, vom FCA bearbeitbare Mailtexte, Logo in Mails, Nutzungsbedingungen zum Annehmen.
- Startzeit-Raster und plattformweite Kapazität je Buchungsstart.
- Vollständige Liste: `docs/offene-punkte.md`.
