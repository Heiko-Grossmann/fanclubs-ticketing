# Mail-Anbieter: Vergleich als Ersatz für Brevo

Stand 05.12.2026. Alle Aussagen aus den offiziellen Seiten der Anbieter (Doku, Preise, AVV), abgerufen am 05.12.2026. Was nicht belegbar war, steht als **offen**. Die Kernaussagen zu Scaleway und Lettermint wurden ein zweites Mal direkt an der Quelle geprüft (wörtliche Zitate). Unabhängige Messungen der Zustellbarkeit bei GMX, Web.de oder T-Online gibt es für keinen Anbieter; das klärt nur ein eigener Probeversand.

## Warum ein Wechsel

Brevo schreibt in Transaktionsmails alle Links auf `sendibt3.com` um, setzt ein Öffnungs-Pixel und einen List-Unsubscribe-Header. GMX stuft die Mails deshalb als Spam ein (`junk:10`), obwohl SPF, DKIM und DMARC bestehen. Abschalten lässt sich das laut Brevo nur im Enterprise-Tarif auf Anfrage; der API-Parameter `removeTrackingPixel` wirkt ebenfalls nur dort, und die Link-Umschreibung bleibt auch bei „anonymem Tracking“ ([Anymail-Doku](https://anymail.readthedocs.io/esps/brevo/), [Brevo-API](https://developers.brevo.com/reference/send-transac-email), [Brevo-Community](https://community.brevo.com/t/no-way-to-disable-by-option-tracking-in-transactional-e-mail/201/28)).

**Antwort des Brevo-Supports vom 07.12.2026 (Ticket #5713784): abgelehnt.** Weder Öffnungs- und Klick-Tracking noch Abmeldelink oder List-Unsubscribe-Header lassen sich für unser Konto abschalten, weil es die Voraussetzungen nicht erfüllt (welche, nennt Brevo nicht). Angeboten wurden:

| Angebot | Bewertung |
|---|---|
| Anonymes Tracking | Ist schon eingeschaltet. Brevo bestätigt, dass die Tracking-Elemente in der Mail bleiben. |
| Einwilligung für Tracking-Pixel je Kontakt | Regelt laut Antwort nur, für wen Öffnungen und Klicks erfasst werden. Dass Pixel oder Link-Umschreibung entfallen, sagt Brevo nicht. |
| Marken-Subdomain (für unser Konto freigeschaltet) | Tracking-Links laufen über eine eigene Subdomain statt über die Brevo-Domain. Könnte die Spam-Einstufung verbessern (ungetestet), Umschreibung und List-Unsubscribe bleiben; braucht voraussichtlich DNS-Einträge beim Hoster. Höchstens Übergangslösung, nicht eingerichtet. |

K.-o.-Kriterien 1 und 2 bleiben verletzt; die Entscheidung für Scaleway gilt weiter.

## K.-o.-Kriterien

1. Kein erzwungenes Tracking: keine Pixel, keine Link-Umschreibung (mindestens dauerhaft abschaltbar, belegt in der Doku).
2. Kein automatischer List-Unsubscribe bei Transaktionsmails.
3. Verarbeitung in der EU, AVV nach Art. 28 DSGVO.
4. SMTP oder Laravel-Treiber, eigene Domain mit DKIM/SPF.

## Übersicht

| | Scaleway TEM | Lettermint | Mailgun (EU) | Mailjet | Sweego | Postmark | Amazon SES (Frankfurt) | Brevo |
|---|---|---|---|---|---|---|---|---|
| Tracking | **gibt es nicht** | standardmäßig aus | per Header/Domain abschaltbar, Standard offen | per Header abschaltbar, Standard offen | je Domain; Klick-Tracking nicht je Mail abschaltbar | standardmäßig aus | nur mit Configuration Set | **erzwungen** |
| List-Unsubscribe bei Transaktion | nein (Inhalt unverändert) | nein | nur wenn eingeschaltet | offen | nein (`transac`) | nein | nur auf Anforderung | **ja, erzwungen** |
| Firma / Daten | FR / nur Paris | NL / NL, DE | US-Firma (Sinch) / EU-Region, Kontodaten global | Sinch (SE) / EU | FR / FR, NL | US / **nur USA** | US / Frankfurt, Zusage offen | FR / FR |
| Unterauftragsverarbeiter außerhalb EU | keine für TEM | keine | ja (Google LLC, Mailgun Inc. u. a.) | ja (u. a. Mailgun Inc., Support) | keine | ja | ja | offen |
| Laravel | SMTP | **eigener Treiber** | eigener Treiber | SMTP | SMTP | eigener Treiber | eigener Treiber | SMTP |
| Absender-Domain | eigene, DKIM + SPF; eigener Return-Path offen | eigene, DKIM + Return-Path-CNAME | Subdomain empfohlen | eigene; Return-Path per Ticket | **Subdomain Pflicht** | eigene, DKIM + Return-Path | eigene, Easy DKIM + MAIL FROM | eigene |
| Kosten 5.000 / 50.000 Mails | ≈ 1,20 € / ≈ 12,50 € | 10 € / 40 € | 15 $ / 35 $ | ab 16,20 € / offen | 10 € / 25 € | 15 $ / 55 $ | ≈ 0,50 $ / ≈ 5 $ | offen |
| Inhalte gespeichert | bis Zustellung, Backups 7 Tage | **28 Tage** (änderbar nur Pro) | 1–5 Tage Logs | offen | 7–90 Tage Logs | 45 Tage | keine Logs ohne Zusatzdienst | offen |
| Bewertung | **Empfehlung** | Ersatzkandidat | möglich, US-Bezug | Fragen offen | Subdomain-Zwang | Daten in USA | US, Aufwand | ausgeschlossen |

**Ausweichweg (entschieden 22.12.2026): Amazon SES (Frankfurt), nur bei Störung von Scaleway** (`MAIL_MAILER=fallback`, `MAIL_FALLBACK_MAILERS=smtp,ses`). Der Postfix des Servers wurde zuerst gewählt und nach dem Zustelltest verworfen: ohne DKIM bei GMX und Microsoft Spam schon bei Einzelmails, Plesk schreibt den Absender auf die alte Domain um, und ein selten genutzter Absender baut nie Reputation auf (Details in `docs/offene-punkte.md`).

Prüfung SES am 22.12.2026, nur offizielle AWS-Seiten:

| Kriterium | Ergebnis | Quelle |
|---|---|---|
| Tracking | nur mit Configuration Set und Event Publishing für Öffnungen/Klicks; ohne das kein Pixel, keine Link-Umschreibung | docs.aws.amazon.com/ses/latest/dg/configure-custom-open-click-domains.html |
| List-Unsubscribe | nur bei `ListManagementOptions` (Kontaktlisten); für Transaktionsmails ausdrücklich weglassen | …/sending-email-subscription-management.html |
| Datenort | Kundenvertrag § 1.4: Inhalte bleiben in der gewählten Region, außer gesetzlich erzwungen; SES-spezifische Aussage **offen** | aws.amazon.com/agreement, aws.amazon.com/compliance/data-privacy-faq |
| AVV | AWS Data Processing Addendum automatisch Teil der Service Terms (§ 1.14), SCC 2021/914 bei Übermittlung; Vertragspartner Amazon Web Services EMEA SARL (Luxemburg) bei Rechnungsadresse in Europa | aws.amazon.com/service-terms, aws.amazon.com/agreement § 12 |
| Unterauftragsverarbeiter | für SES bei EU-Konten keine gelistet; Support nur, wenn wir Daten in einer Anfrage teilen | aws.amazon.com/compliance/sub-processors |
| Gespeichert | Ereignisdaten nur bei eingerichtetem Ziel; Unterdrückungsliste (harte Bounces) bis zur Löschung; keine Aussage zur Speicherung von Inhalten (**offen**) | …/deleting-personal-data.html |
| DNS | Easy DKIM: 3 CNAMEs `{token}._domainkey` → `{token}.dkim.amazonses.com`; eigene MAIL-FROM-Domain optional (MX + SPF), für DMARC nicht nötig (DKIM ausgerichtet) | …/send-email-authentication-dkim-easy.html, …/mail-from.html |
| Freischaltung | Sandbox: nur an bestätigte Adressen, 200/Tag; Antrag „Production access“ (Transaktional), Prüfung bis 96 h, Ablehnung möglich | …/request-production-access.html |
| SMTP | `email-smtp.eu-central-1.amazonaws.com:587` STARTTLS; SMTP-Zugang über IAM-Benutzer nur mit `ses:SendRawEmail` | …/smtp-credentials.html, docs.aws.amazon.com/general/latest/gr/ses.html |
| Rückläufer | Unterdrückungsliste für Konten seit 2019 standardmäßig an; Rückmeldungen Pflicht, per Mail-Benachrichtigung genügt (kein SNS-Endpunkt nötig); Ziele: Bounces < 2 %, Beschwerden < 0,1 % | …/sending-email-suppression-list.html, …/monitor-sending-activity.html |
| USA-Übermittlung | Amazon Web Services, Inc. ist unter dem EU-U.S. Data Privacy Framework zertifiziert (laut AWS, Liste auf dataprivacyframework.gov nicht selbst geprüft) | aws.amazon.com/compliance/eu-us-data-privacy-framework, aws.amazon.com/privacy |
| Kosten | à la carte 0,10 $ je 1.000 Mails ohne Grundgebühr; neue Konten starten seit 21.07.2026 im Plan „Essentials“ (0,16 $ je 1.000, ohne Grundgebühr) | aws.amazon.com/ses/pricing |

Bewertung: K.-o.-Kriterien erfüllt (kein erzwungenes Tracking, kein List-Unsubscribe, EU-Region, AVV). Restrisiken: US-Mutterkonzern (wie bei Microsoft 365, EU-U.S. DPF und SCC), Freischaltung liegt bei AWS.

**Entscheidung 05.12.2026: Scaleway Transactional Email.** Umstellung zusammen mit dem Domainwechsel (siehe unten und `docs/offene-punkte.md`).

## Empfehlung: Scaleway Transactional Email

**Gründe:**
- Tracking ist nicht nur abschaltbar, es existiert nicht: „Transactional Email does not add tracking pixels, rewrite links, track clicks, or measure recipient engagement.“ Inhalt und Header gehen unverändert hinaus, ergänzt werden nur technische Header zur Absenderdomain ([Datenschutz-Doku](https://www.scaleway.com/en/docs/transactional-email/reference-content/data-privacy/), Quelle im [Doku-Repository](https://github.com/scaleway/docs-content/blob/main/pages/transactional-email/reference-content/data-privacy.mdx)).
- Nur Region Paris; laut Doku wird nichts außerhalb der EU repliziert, zwischengespeichert oder gesichert. Für TEM keine eigenen Unterauftragsverarbeiter ([Unterauftragsverarbeiter](https://www.scaleway.com/en/subprocessorlist/)). AVV: [Vertragsseite](https://www.scaleway.com/en/contracts/).
- Inhalte werden nach der Zustellung gelöscht (spätestens nach den Zustellversuchen), verschlüsselte Backups bleiben 7 Tage. Für Login-Codes und Zahlungsaufforderungen besser als 28 Tage (Lettermint) oder 45 Tage (Postmark).
- SMTP `smtp.tem.scaleway.com`, Port 587 mit STARTTLS; in Laravel nur `.env`, kein neues Paket ([SMTP-Doku](https://www.scaleway.com/en/docs/transactional-email/reference-content/smtp-configuration/)).
- Günstig: 300 Mails im Monat frei, danach 0,25 € je 1.000, keine Grundgebühr. **Ab 01.01.2027 0,40 € je 1.000** (5.000 Mails ≈ 1,90 €, 50.000 ≈ 19,90 €; [Preisänderung](https://www.scaleway.com/en/transactional-email-tem/pricing-update-january-2027/), geprüft 08.12.2026). Die Empfehlung ändert sich dadurch nicht.
- Am Markt seit Mai 2023, Betreiber ist ein großer europäischer Cloud-Anbieter.

**Einschränkungen, vor dem Livegang zu klären:**
- **Kontingent:** Standard sind 10.000 Mails im Monat. Erhöhung über den Support nach Prüfung von Zahlungsmittel und Identität ([Limits](https://www.scaleway.com/en/docs/transactional-email/reference-content/tem-capabilities-and-limits/)). Rechtzeitig beantragen; außerdem nach Grenzen je Minute fragen (Spitzen am Buchungsstart).
- **Metadaten** (Absender, Empfänger, Betreff, IP, Zustellversuche) bleiben gespeichert, solange die Domain aktiv ist; Scaleway will das 2027 verkürzen. In Datenschutzerklärung und Löschkonzept aufnehmen; Betreffzeilen enthalten bei uns Fanclub-Namen, aber keine Login-Codes.
- **Eigener Return-Path** nicht dokumentiert (offen). DMARC besteht trotzdem über DKIM auf der eigenen Domain; SPF bekommt `include:_spf.tem.scaleway.com`.
- Höchstens 10 Empfänger je Mail (bei uns immer 1). Keine rekursiven SPF-Includes.
- Wie der AVV abgeschlossen wird (automatisch mit den AGB oder Unterschrift): offen, beim Anlegen des Kontos prüfen.
- Keine eigene Mail-Ansicht im Dashboard wie bei Brevo; Fehlersuche über Status und Webhooks.

**Ersatzkandidat: Lettermint** (NL, Tracking standardmäßig aus, eigener Laravel-Treiber, keine Unterauftragsverarbeiter außerhalb der EU, [Tracking](https://lettermint.co/docs/platform/emails/tracking/introduction), [AVV](https://lettermint.co/dpa)). Nachteile: Inhalte werden 28 Tage gespeichert, kürzer nur im Pro-Tarif ([Aufbewahrung](https://lettermint.co/docs/platform/emails/data-retention)); sehr junges Unternehmen (seit 2025); Teamprüfung vor dem Produktivversand.

**Nicht empfohlen:**
- Postmark: technisch sauber, aber Daten nur in den USA, keine EU-Server geplant ([EU-Datenschutz](https://postmarkapp.com/eu-privacy)).
- Amazon SES: Tracking nur mit Configuration Set, sehr günstig, aber US-Konzern ohne ausdrückliche Zusage zum Datenort, Sandbox-Antrag und eigener SNS-Endpunkt für Bounces nötig.
- Mailgun EU: Tracking abschaltbar, aber US-Gesellschaft mit US-Unterauftragsverarbeitern; Logs im kleinen Tarif nur 1 Tag.
- Mailjet: EU-Hosting, aber Standard des Trackings und List-Unsubscribe bei SMTP offen; Doku nicht automatisch prüfbar. Nur nach Testversand.
- Sweego: Versand nur über Subdomain (`noreply@mail.…`), Klick-Tracking nicht je Mail abschaltbar.
- Brevo: Tracking und List-Unsubscribe erzwungen.

## Eigener Mailserver auf dem vServer (geprüft 05.12.2026)

Plesk bringt Postfix mit, der Dienst läuft. Befund (nur lesend geprüft):
- Ausgehend Port 25 offen (getestet zu GMX und Gmail), ausgehende IP `37.218.255.177`, kein IPv6.
- **Reverse-DNS (PTR) ist ein Platzhalter des Hosters: `vm56458.example.com`.** Große Postfächer (GMX, Web.de, T-Online, Microsoft) lehnen Mails von Servern ohne passenden PTR ab oder stufen sie ab. Ändern kann den PTR nur der Hoster.
- Auf den geprüften Blocklisten (Spamhaus ZEN, SpamCop, Barracuda, PSBL, Mailspike, UCEPROTECT 1/2) nicht gelistet. Einschränkung: Spamhaus beantwortet Abfragen über manche Resolver nicht zuverlässig.

Bewertung:
- Vorteile: kein weiterer Dienstleister, kein zusätzlicher AVV, kein Tracking, keine laufenden Kosten, volle Kontrolle.
- Nachteile:
  - Die IP hat keinen Versand-Ruf. Neue IPs werden von GMX, T-Online und Microsoft anfangs gedrosselt oder zurückgestellt. Am Buchungsstart müssen Login-Codes aber in Sekunden ankommen; genau dort wäre das Risiko am größten.
  - Die IP teilen sich alle Projekte auf dem vServer (`SERVER.md`); Probleme eines Projekts treffen alle.
  - Betrieb liegt bei uns: PTR, DKIM in Plesk, SPF, Blocklisten und Warteschlange überwachen, Bounces auswerten (die App wertet heute keine aus), Entsperranträge bei Microsoft und Co. Kein zweiter Weg, wenn die IP gesperrt wird.
  - T-Online verlangt nach unserem Kenntnisstand für einliefernde Server eine erreichbare Website mit Impressum unter dem Hostnamen des PTR; vor einer Entscheidung bei T-Online prüfen (offen).
- Ergebnis: als Hauptweg **nicht empfohlen**. Denkbar später als Ausweichweg über Laravels `failover`-Mailer, falls der Anbieter ausfällt; dann vorher PTR setzen lassen (gehört in dieselbe Hoster-Mail wie die DNS-Einträge) und die IP mit wenig Versand „anwärmen“.

## Umstellung (zusammen mit dem Domainwechsel)

1. Scaleway-Konto (CUADRUM, Projekt „Ticketing“, Region Paris): angelegt 08.12.2026, Identität bestätigt, **Essential gebucht am 09.12.2026**. Zahlungsmittel: Karte, **läuft im Januar 2027 ab** (neue Karte oder SEPA-Lastschrift hinterlegen, sonst droht Ausfall). Offen: AVV prüfen und ablegen.
2. Domain `fanclub-ticketing.de` in TEM angelegt (09.12.2026). SMTP-Benutzername ist die Projekt-ID, die auch im DKIM-Namen steht (`<Projekt-ID>._domainkey`). DNS-Einträge und Text der Hoster-Mail: `docs/hoster-mail-dns-2026-12.md` (ohne den vorgeschlagenen Blackhole-MX und ohne Microsoft 365).
   - Stand 11.12.2026: DNS gesetzt, Domain „Verified“. Zugang über IAM-Anwendung `fanclub-ticketing-mail` (ohne Konsolenzugang) mit Richtlinie `fanclub-ticketing-mail-send`: nur `TransactionalEmailEmailSmtpCreate`, nur Projekt „Ticketing“, keine IP-Bedingung. Je Umgebung ein API-Schlüssel (Beschreibung `staging …` bzw. `production …`); SMTP-Benutzer = Projekt-ID, Passwort = Secret Key, nur in der Server-`.env`. **API-Schlüssel laufen nach höchstens 1 Jahr ab** (Organisationsvorgabe): rechtzeitig neuen Schlüssel erzeugen, in der `.env` tauschen, alten löschen.
3. Kontingent-Erhöhung beantragen (Bedarf bis 50.000 im Monat, Spitzen am Buchungsstart).
4. Probeversand an eigene Adressen bei GMX, Web.de, Gmail und Outlook: Posteingang statt Spam, Header ohne Tracking, Links unverändert.
   - 11.12.2026, Staging → cuadrum.de (Microsoft 365): zugestellt in 1 s, `spf=pass`, `dkim=pass` (d=fanclub-ticketing.de), `dmarc=pass`, `compauth=pass`, Spam-Wert SCL 1 (kein Spam). Keine Tracking-Pixel, Links unverändert (nur Impressum/Datenschutz). Versand von `phan-van6.scw-tem.cloud` (IPv6, PTR passend).
   - 11.12.2026, Staging → GMX und Gmail (Mails „Dein Fanclub ist freigeschaltet“ aus dem echten Ablauf): beide zugestellt (1 s bzw. 13 s) und laut Nutzer angekommen. Web.de nicht getestet (gleiche Infrastruktur wie GMX), T-Online und Outlook.com nicht getestet (Staging lässt nur cuadrum.de, gmx.de, gmail.com zu).
5. **Staging und Produktion umgestellt am 11.12.2026** (Probemails zugestellt), dazu `LEGAL_MAIL_PROVIDER` auf Scaleway. `.env` Staging, dann Produktion: `MAIL_HOST=smtp.tem.scaleway.com`, `MAIL_PORT=587`, `MAIL_USERNAME=<Project-ID>`, `MAIL_PASSWORD=<IAM-API-Schlüssel>` (nur in der Server-`.env`), `MAIL_ENCRYPTION=tls`; `.env.*.example` anpassen.
6. Datenschutzerklärung (`LEGAL_MAIL_PROVIDER`), AVV-Anlage Unterauftragsverarbeiter, TOM, `docs/architektur.md`, `SERVER.md`, CLAUDE.md (Tabelle Technik, Abschnitt Mails) aktualisieren.
7. **Brevo-Konto gelöscht am 11.12.2026.** Die Brevo-DNS-Einträge der alten Domain `fanclubs-ticketing.de` wirken ohne Konto nicht mehr und entfallen mit der gekündigten Domain.
