# Idee: Zahlungseingänge automatisch abrufen (Stand 30.11.2026, noch nicht entschieden)

## Ausgangslage

- Heute markiert der Admin Zahlungen von Hand als „bezahlt“. Geplant war bisher (Phase 3) ein Import von Kontoauszügen (CSV/camt.053).
- Problem: Kontoauszüge kommen spät, viele Zahlungen sind aber zeitkritisch (Zahlungsfrist wenige Tage vor dem Spiel, danach Zuweisung).
- Idee: Umsätze direkt bei der Bank abrufen, z. B. mit Hibiscus (FinTS/HBCI), und automatisch über den Verwendungszweck (Bestellnummer) abgleichen.
- Dafür ein eigener vServer nur für Banking, nutzbar für mehrere Kunden/Anwendungen; zusätzlich als Backup-Ziel.

## Einschätzung

**Technik**
- Hibiscus selbst ist eine Desktop-Anwendung (Jameica). Für den Server passt der **Hibiscus Payment-Server** (ohne Oberfläche, mit Schnittstelle) oder direkt die Bibliothek hbci4java.
- Per FinTS sind Umsätze jederzeit abrufbar, auch untertägig und vorgemerkte Umsätze. Das löst das Zeitproblem.
- Die starke Kundenauthentifizierung (PSD2) verlangt für den Umsatzabruf regelmäßig eine neue TAN (je nach Bank alle 90 bzw. 180 Tage). Dafür braucht es einen Ablauf, bei dem der Fanclub die TAN bestätigt, und eine Erinnerung vor Ablauf.
- Der Server muss die Zugangsdaten (PIN) jedes Fanclubs dauerhaft speichern. Das ist das wertvollste Ziel für Angreifer im ganzen System.

**Recht (vor jeder Umsetzung klären)**
- Wer für Dritte (die Fanclubs) deren Kontoumsätze abruft, erbringt möglicherweise einen **Kontoinformationsdienst** nach ZAG, der bei der BaFin registriert sein muss. Das gilt auch, wenn kein Geld über die Plattform fließt. Vor der Umsetzung rechtlich prüfen lassen.
- Alternative ohne eigene Registrierung: einen lizenzierten Anbieter für Kontoinformationen einbinden (z. B. finAPI oder Tink). Der Fanclub stimmt dort zu, die Plattform erhält nur die Umsätze. Kosten und Verfügbarkeit der Anbieter prüfen.
- Datenschutz: Nur eingehende Zahlungen übernehmen, die zu einer Bestellnummer passen; alle anderen Umsätze des Fanclub-Kontos sofort verwerfen, nicht speichern.

**Server**
- Eigener Banking-Server ist richtig: kleinste Angriffsfläche, kein Plesk, kein Webauftritt.
- Als KVM statt OpenVZ/Virtuozzo, damit Firewall und Kernel-Schutz funktionieren.
- Verbindung zur Plattform nur über einen verschlüsselten Tunnel (z. B. WireGuard) mit festem Gegenüber. Die Plattform holt abgeglichene Zahlungen ab oder bekommt sie zugeschickt; das Internet erreicht den Banking-Server nur per SSH-Schlüssel.
- PINs verschlüsselt ablegen; SSH nur per Schlüssel; automatische Sicherheitsupdates; Protokoll jedes Abrufs.

**Backups auf demselben Server: eher nicht**
- Backups und Banking haben gegensätzliche Anforderungen. Ein Backup-Ziel nimmt Daten von vielen Servern an und hat dafür Zugänge. Ein Banking-Server soll möglichst nichts annehmen.
- Ein Backup-Server beim selben Provider schützt nicht vor einem Ausfall des Providers.
- Besser: ein günstiger Speicher bei einem anderen Anbieter mit SFTP-Zugang, z. B. eine Hetzner Storage Box. Plesk kann per SFTP direkt dorthin sichern.
- Wenn doch ein eigener Server: Sicherungen „ziehen“ statt „schieben“ lassen (der Backup-Server holt die Daten, die Quell-Server können alte Sicherungen nicht löschen) oder borg/restic im Nur-Anhängen-Modus.

## Nächste Schritte (wenn die Idee weiterverfolgt wird)

1. Rechtliche Frage klären (Kontoinformationsdienst, eigene Registrierung oder Anbieter).
2. Je nach Ergebnis: Hibiscus Payment-Server auf eigenem Server oder Anbieter mit Schnittstelle.
3. In der App: Abgleich Umsatz → Zahlungsaufforderung (Verwendungszweck, Betrag), Vorschlag „bezahlt“ zur Bestätigung durch den Admin, Protokoll.
