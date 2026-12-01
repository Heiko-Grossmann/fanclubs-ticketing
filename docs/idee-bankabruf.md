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

## Ergänzungen (01.12.2026)

**ZAG** = Zahlungsdiensteaufsichtsgesetz (deutsche Umsetzung der EU-Zahlungsdiensterichtlinie PSD2, Aufsicht BaFin). Geld annehmen/weiterleiten ist erlaubnispflichtig (deshalb fließt Geld nie über die Plattform); Kontoumsätze für andere abrufen ist ein Kontoinformationsdienst und registrierungspflichtig (§ 34 ZAG).

**Registrierung hängt an der Tätigkeit, nicht an der Software**
- Eigener Abruf (Hibiscus Payment-Server / hbci4java) mit den Zugangsdaten der Fanclubs: CUADRUM erbringt sehr wahrscheinlich selbst einen Kontoinformationsdienst → Registrierung mit Anforderungen an Organisation, IT-Sicherheit und Berufshaftpflicht. Für ein kleines SaaS hoher Aufwand.
- Über einen lizenzierten Anbieter (finAPI, Tink o. Ä.): der Anbieter erbringt den Dienst, der Fanclub stimmt dort zu, CUADRUM erhält die Umsätze per Schnittstelle → in der Regel keine eigene Registrierung; die Rollenverteilung muss der Anbietervertrag ausdrücklich abdecken.
- Grauzone: Fanclub betreibt die Software selbst für sein eigenes Konto (kein Dienst für Dritte) – liegt sie auf unserem Server, rufen wieder wir ab.
- Keine Rechtsberatung; vor einer Entscheidung von jemandem mit ZAG-Erfahrung prüfen lassen.

**Was die Registrierung als Kontoinformationsdienst bedeutet** (§§ 34–37 ZAG; genaue Unterlagen in der [BaFin-Übersicht zum Registrierungsantrag](https://www.bafin.de/SharedDocs/Downloads/DE/Leitfaden/BA/Tabellarische_Uebersicht_Registrierungsantrag_ZAG.pdf?__blob=publicationFile&v=2) gegenprüfen)
- Ablauf: Antrag bei der BaFin; Entscheidung binnen drei Monaten ab vollständigen Unterlagen; Auflagen möglich; Veröffentlichung im Bundesanzeiger und Eintrag ins Register (auch EBA). Ablehnung bei fehlenden Angaben oder fehlender Haftpflichtversicherung (§ 35).
- Antragsinhalt (§ 34 mit Verweisen auf § 10): Geschäftsmodell und Geschäftsplan mit Budgetplanung; Unternehmensführung und interne Kontrollen; Sicherheitskonzept mit Risikobewertung (Schutz der Zugangsdaten, Zugriffskontrolle, Verschlüsselung); Verfahren für Sicherheitsvorfälle inkl. Meldung an die BaFin; Notfallplanung; Zuverlässigkeit und fachliche Eignung der Geschäftsleiter; Rechtsform, Satzung, Sitz in Deutschland.
- Berufshaftpflichtversicherung (§ 36): deckt unberechtigten oder betrügerischen Zugriff auf Kontodaten gegenüber Bank und Kontoinhaber, Versicherer in Deutschland zugelassen, Mindestsumme nach EBA-Formel. Kein Mindestkapital (Unterschied zur vollen Erlaubnis).
- Laufend: BaFin-Aufsicht (Vorfälle melden, Risikomanagement, Änderungen anzeigen, Aufsichtsumlage); nach meinem Kenntnisstand seit 2025 auch EU-Verordnung DORA (IT-Risikomanagement, Tests, Vorgaben für Dienstleister wie den Hoster; Umfang für kleine Anbieter prüfen); Zugang zu Banken in der Regel über die PSD2-Schnittstellen mit eIDAS-Zertifikat (QWAC, jährliche Kosten), nicht über FinTS mit Kunden-PINs.
- Einordnung: für CUADRUM unverhältnismäßig, solange es nur wenige Fanclubs gibt → CSV-Abgleich, später lizenzierter Anbieter. Keine Rechtsberatung.

**Kosten der Anbieter** (keine veröffentlichten Preise, nur Angebote auf Anfrage; Fundstellen unbestätigt und widersprüchlich)
- finAPI: alte Angabe 1,30 € je Konto ([DATEV-Community](https://www.datev-community.de/t5/Betriebliches-Rechnungswesen/Frage-an-alle-finAPI-Umsteller/td-p/40811)), Blog-Schätzung „ab ca. 200 €/Monat“ für KMU ([Liquiditätsplaner](https://www.xn--liquidittsplaner-2nb.de/blog/de-sub-tools-und-software-api-bankdaten-liquiditaet)); eine Hausverwaltungssoftware gibt die finAPI-Anbindung pauschal für 39 €/Monat an ihre Kunden weiter ([CasaManager](https://casamanager.de/funktionen/banking-finapi/)).
- Tink: Drittseiten nennen ca. 0,50 € je Nutzer und Monat bzw. 0,10–0,50 € je Konto und Monat, andere 2.000–5.000 €/Monat für Unternehmenskunden ([fynteq](https://fynteq.com/insights/open-banking-providers-germany), [Merchant Machine](https://merchantmachine.co.uk/open-banking-payments/tink/)).
- Entscheidend bei wenigen Fanclubs: Mindestumsatz, Einrichtungsgebühr, Laufzeit – direkt anfragen.

**Server: KVM statt Container**
- KVM = volle Virtualisierung mit eigenem Kernel, gut abgeschottet. Der heutige Server ist ein OpenVZ/Virtuozzo-Container: alle Kunden teilen den Kernel des Providers (eingeschränkte Firewall, WireGuard nur als Userspace-Variante, schwächere Abschottung).
- Für einen Server mit Bank-PINs wäre KVM klar besser; bei webspace-verkauf.de nachfragen, ob KVM angeboten wird. Notfalls Container mit SSH-Tunnel statt WireGuard, Fail2Ban, ohne Plesk, nur Schlüssel-Zugang.
- Mit einem lizenzierten Anbieter entfällt der eigene Banking-Server.

**Pragmatische Zwischenlösung: Umsatz-CSV hochladen**
- Das Zeitproblem betrifft vor allem gedruckte/monatliche Kontoauszüge. Umsätze lassen sich im Online-Banking praktisch jeder Bank noch am selben Tag als CSV exportieren.
- Ablauf: Fanclub-Admin lädt in der Zahlungsphase täglich den Umsatz-Export hoch, die Plattform gleicht automatisch über die Bestellnummer (Verwendungszweck) und den Betrag ab und schlägt „bezahlt“ vor; der Admin bestätigt.
- Keine Bankzugangsdaten auf der Plattform, keine Regulierung, kein zusätzlicher Server. Entspricht dem geplanten Kontoauszug-Import (Phase 3), nur mit dem Umsatz-Export statt des Monatsauszugs.
- Empfohlene Reihenfolge: erst CSV-Abgleich bauen, automatischen Abruf (Anbieter) später entscheiden.
