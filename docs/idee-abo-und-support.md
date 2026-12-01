# Idee: Support-Zugang, Testphase, Abo-Stufen (Stand 01.12.2026, noch nicht entschieden)

## Ausgangslage im Code

- Plattform-Admin ist ein Schalter am Konto (`users.is_platform_admin`), nur per Konsole vergeben. Er verwaltet Fanclubs unter `/plattform`, kommt aber **nicht** in den Admin-Bereich eines Fanclubs (`EnsureFanclubAdmin` verlangt eine Admin-Mitgliedschaft im Fanclub).
- Rollen je Fanclub: `member` und `admin` (`MembershipRole`).
- Tarif ist Freitext (`fanclubs.plan`, Vorschläge in `config/platform.php`), dazu `contract_ends_at`. Keine Testphase, keine Funktionssperren nach Tarif, keine Abrechnung.

## 1. Support-Benutzer mit Zugriff auf alle Fanclubs (umgesetzt 01.12.2026)

Umgesetzt wie vorgeschlagen, abweichend: Support ist ein zweiter Schalter am Konto (`is_platform_support`) statt einer Plattform-Rolle. Keine Freigabe durch den Fanclub (Entscheidung 01.12.2026); Support-Konten nur mit Firmenadresse, nie zugleich Fanclub-Mitglied (Entscheidung 01.12.2026, technisch erzwungen); Transparenz über Anzeige und Protokoll. 2FA von Plattform-Admins und Support setzt ein Plattform-Admin in der Oberfläche zurück (nicht die eigene). Beschreibung in `CLAUDE.md` (Code-Konventionen) und `docs/zugaenge-und-rollen.md`.

**Vorschlag**
- Plattform-Rolle statt Schalter: `platform_role` = `admin` / `support` (null = keine). Plattform-Admins dürfen Support-Benutzer in der Oberfläche anlegen und entfernen (protokolliert). Plattform-Admins selbst weiter nur per Konsole.
- Zugriff auf einen Fanclub nicht dauerhaft, sondern als **Support-Sitzung**: Button „Fanclub als Support öffnen“ mit Pflichtfeld Anlass (z. B. Ticket/Anfrage), zeitlich begrenzt (z. B. 2 Stunden), deutlicher Hinweisbalken im Admin-Bereich.
- Jede Aktion in der Sitzung ins Audit-Log mit Kennzeichen „Support“ und Anlass; der Fanclub-Admin sieht das im Änderungsprotokoll. Start und Ende der Sitzung ebenfalls protokollieren.
- 2FA Pflicht für Support und Plattform-Admins (wie heute für Admin-Bereiche).
- Kein „Anmelden als Mitglied“ (Impersonation). Wenn nötig, später nur lesend.

**Bewertung**
- Datenschutzrechtlich zulässig: CUADRUM ist Auftragsverarbeiter, Support ist Teil der Leistung. Voraussetzung: Support-Mitarbeitende auf Vertraulichkeit verpflichtet, Zugriff protokolliert, im AVV (§ 3 Nr. 1) und in der TOM (1.3 Zugriffskontrolle) beschrieben.
- Dauerhafter Vollzugriff ohne Anlass und Protokoll wäre einfacher, ist aber schwer zu rechtfertigen und für Fanclubs ein Verkaufshindernis.
- Technisch: Die Support-Sitzung setzt den Fanclub-Kontext und ersetzt die Prüfung „Admin-Mitgliedschaft“ in `EnsureFanclubAdmin`. Mandantentrennung bleibt unverändert. Tests: Support ohne Sitzung kein Zugriff, Sitzung läuft ab, Audit-Kennzeichen gesetzt.

## 2. Testphase 30 Tage, danach Abo

**Vorschlag**
- Fanclub-Anfrage bleibt mit Freigabe durch den Plattform-Admin (Schutz vor Missbrauch und Spam, Plausibilität des Fanclubs). Mit der Freigabe startet die Testphase: `trial_ends_at` = Freigabe + 30 Tage.
- Bei der Anfrage: Nutzungsbedingungen und AVV bestätigen (elektronische Form genügt nach Art. 28 Abs. 9 DSGVO; Zeitpunkt und Fassung speichern).
- Erinnerungen per Mail 7 Tage und 1 Tag vor Ablauf.
- Ohne Abo nach Ablauf: **nur lesen** (keine neuen Fahrten, keine neuen Buchungen), Exporte bleiben möglich. Nicht sofort sperren, wenn gerade eine Buchungs- oder Zahlungsphase läuft. Nach weiteren z. B. 30 Tagen ohne Vertrag: Daten löschen (AVV § 6), vorher ankündigen.
- Felder: `trial_ends_at`, `plan` als Schlüssel statt Freitext, `subscription_status` (`trial`/`active`/`past_due`/`cancelled`), vorhandenes `contract_ends_at`.

**Zu klären**
- Abrechnungszeitraum: Fußballsaison legt **jährliche Zahlung** nahe (einfacher für Vereinskassen, weniger Zahlungsvorgänge); monatlich als Option.
- Vertragspartner sind meist Vereine (e. V.) oder lose Fanclubs. Ein e. V. ist kein Verbraucher (§ 13 BGB), lose Zusammenschlüsse prüfen lassen (Widerrufsrecht, Preisangaben brutto/netto).

## 3. Zahlung der Abos (CUADRUM erhält eigenes Geld → kein ZAG-Thema)

| Weg | Aufwand | Kosten | Eignung |
| --- | --- | --- | --- |
| Rechnung + Überweisung aus der vorhandenen Buchhaltungssoftware | gering | keine | Start, wenige Fanclubs, jährliche Zahlung |
| SEPA-Lastschrift selbst (Gläubiger-ID bei der Bundesbank, Mandat, Einzug über die Hausbank) | mittel | Bankgebühren | ab etwa 10 Fanclubs, Rücklastschriften selbst bearbeiten |
| Zahlungsanbieter mit Abo-Funktion: Stripe Billing, Mollie, GoCardless (Laravel Cashier gibt es für Stripe und Paddle, für Mollie als Community-Paket) | mittel bis hoch | Gebühr je Zahlung plus ggf. Abo-Aufschlag | wenn Selbstbedienung (Abo abschließen, Karte/Lastschrift hinterlegen) gewünscht ist |
| Merchant of Record (Paddle, Lemon Squeezy) | gering | höhere Gebühren | eher für internationalen Verkauf, für deutsche Vereine kaum nötig |

- **E-Rechnung:** Im B2B-Bereich muss CUADRUM spätestens ab 2027/2028 E-Rechnungen (XRechnung/ZUGFeRD) ausstellen. Rechnungen deshalb aus der Buchhaltungssoftware oder dem Zahlungsanbieter erzeugen lassen, nicht selbst in der Plattform bauen.
- Empfehlung: zunächst Jahresrechnung aus der Buchhaltung, Status in der Plattform setzt der Plattform-Admin von Hand. Zahlungsanbieter erst, wenn die Zahl der Fanclubs das rechtfertigt. Dann ist der Anbieter für Kartendaten verantwortlich, die Plattform speichert keine Zahlungsdaten.

## 4. Abo-Stufen

**Standard: Zahlungseingang manuell oder per Import**
- Fanclub-Admin markiert „bezahlt“ (heute schon) oder lädt den Umsatz-Export der Bank (CSV/camt) hoch, die Plattform schlägt Treffer über Bestellnummer und Betrag vor (siehe `docs/idee-bankabruf.md`, CSV-Zwischenlösung).
- Neue Rolle **Kassierer** (`MembershipRole::Treasurer`): sieht Bestellungen und Zahlungsaufforderungen, darf nur „bezahlt“ setzen und Umsätze importieren; keine Fahrten, Mitglieder, Einstellungen. 2FA Pflicht, weil Personen- und Zahlungsdaten sichtbar sind. Feste Rollen statt frei konfigurierbarer Rechte, solange es nur wenige Rollen gibt.
- Kassierer-Rolle in allen Stufen anbieten (kein Grund für einen Aufpreis).

**Premium: automatischer Zahlungsabgleich über finAPI oder Tink**
- Anbindung: Fanclub-Admin verbindet das Vereinskonto im Formular des Anbieters (finAPI Web Form bzw. Tink Link). PIN und TAN gibt er nur beim Anbieter ein, die Plattform sieht sie nie. Der Anbieter liefert danach die Umsätze per Schnittstelle; Abruf z. B. stündlich, in der Zahlungsphase öfter, oder per Webhook.
- Abgleich mit demselben Matching wie beim CSV-Import (eine Logik, zwei Quellen). Nur passende Zahlungseingänge übernehmen, alles andere verwerfen.
- „Bezahlt“ zunächst als Vorschlag mit Bestätigung, später optional automatisch bei eindeutigem Treffer (Bestellnummer und Betrag exakt).
- Die Zustimmung zum Kontozugriff läuft regelmäßig ab (typisch 180 Tage) → Erinnerung an den Fanclub-Admin, Status „Verbindung erneuern“.
- Vorab beim Anbieter klären: Vertragsmodell (CUADRUM als Kunde unter der Lizenz des Anbieters, damit keine eigene BaFin-Registrierung), Kosten je Konto/Monat und Mindestumsatz, Rolle im Datenschutz (Unterauftragsverarbeiter oder eigener Verantwortlicher) → Anlage 3 des AVV.
- Preis der Stufe muss die Anbieterkosten je Konto decken.

**Technik für Stufen**
- `plan` als Schlüssel mit Funktionsliste in `config/platform.php` (z. B. `bank_import`, `bank_sync`), Abfrage über eine Methode wie `Fanclub::hasFeature()`; Preise nicht im Code.
- Testphase mit vollem Funktionsumfang oder Standard? Entscheidung offen.

## Vorgeschlagene Reihenfolge

1. Support-Rolle und Support-Sitzung (vor dem zweiten Fanclub sinnvoll).
2. Kassierer-Rolle.
3. Umsatz-Import mit Abgleich (war ohnehin Phase 3).
4. Tarif als Schlüssel mit Funktionen, Testphase mit Ablauf und Erinnerungen.
5. Abrechnung zunächst manuell; Zahlungsanbieter später.
6. Premium mit finAPI/Tink nach Angebot und Vertragsprüfung.

Jeder Punkt ändert Datenmodell oder Sicherheit → danach `docs/architektur.md`, TOM und ggf. AVV anpassen.
