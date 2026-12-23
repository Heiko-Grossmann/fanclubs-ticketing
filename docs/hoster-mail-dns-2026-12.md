# Hoster-Mail: DNS-Einträge für `fanclub-ticketing.de` (Scaleway, Microsoft 365)

Stand: 15.12.2026, **alle Einträge gesetzt und geprüft, Domain in Microsoft 365 „Fehlerfrei“**; Postfächer `info@` und `support@` angelegt, Empfang getestet, Test des Versands offen. Verlauf: **Mail 1 verschickt am 09.12.2026 und umgesetzt** (bis auf Autodiscover), Mail 2 verschickt am 11.12.2026, vom Hoster fehlerhaft umgesetzt, Korrektur in Mail 3 (verschickt 14.12.2026, teilweise umgesetzt), Rest in Mail 4 (verschickt 14.12.2026, umgesetzt 15.12.2026). Ursprünglich zwei Mails: Microsoft zeigt MX und DKIM erst, wenn die Domain per TXT bestätigt ist (Domain am 09.12.2026 im M365 Admin Center hinzugefügt, Status „Setup unvollständig“); diese Werte sind je Tenant verschieden und lassen sich nicht vorab ableiten. Empfänger: Support von webspace-verkauf.de (DNS liegt dort, nicht in Plesk). Werte aus der Scaleway-Konsole (Transactional Email → Domain `fanclub-ticketing.de` → DNS Records). Der DKIM-Wert ist ein öffentlicher Schlüssel und darf im Repo stehen.

Stand der Zone vorher (geprüft 09.12.2026): MX `0 mail.fanclub-ticketing.de` (zeigt auf den vServer), TXT `v=spf1 a mx  -all`, kein DMARC, kein DKIM.

## Mail 1 (jetzt)

Betreff: DNS-Einträge für fanclub-ticketing.de

Guten Tag,

bitte setzen Sie für die Domain **fanclub-ticketing.de** (Kundennummer: _bitte eintragen_) folgende DNS-Einträge:

1. **SPF ändern** (TXT auf `fanclub-ticketing.de`): den bestehenden Eintrag `v=spf1 a mx  -all` ersetzen durch

   `v=spf1 a mx include:_spf.tem.scaleway.com include:spf.protection.outlook.com -all`

   **Zusätzlich neu** (TXT auf `fanclub-ticketing.de`, als eigener Eintrag neben dem SPF): `MS=ms52511613`

2. **DKIM neu** (TXT), Name `a4838a46-763d-4e4e-8419-74ab031a2804._domainkey.fanclub-ticketing.de`, Wert (eine Zeile; falls Ihr System mehr als 255 Zeichen nicht in einem Stück annimmt, bitte in mehrere Zeichenketten aufteilen):

   `v=DKIM1; h=sha256; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA3akA/BHtxXRkoSUwJTImunSxklOnOr7pHrLNlfaE9PP/6nKiJ3kpTJH9bhZ69IclsJRePRaaBQKmmM3PC3ZSmjo0ZGz8val1717Nf5cRi1cjleYj3C6ApVBQSZwKFvcV78tdO6LY5jHkNIQbPxrKPAp/JamODwFMovaN5IJxXe7G41cBleYuuXMbnBuo7kKArR2K2J2/SVT09Eplg8a3FXg8JpnzXNxVPksCsehDJLFAPBPnjW/N3JHpI7RZPDoLl9yGqidI2ynqG4k/XOAVfT1DwBxCkHPJQD3rD/wgP+GwmtfYnRi2BrroPMHHaa1uUunpY/mmSZmgAKKOlAE5gQIDAQAB`

3. **DMARC neu** (TXT), Name `_dmarc.fanclub-ticketing.de`, Wert:

   `v=DMARC1; p=none`

4. **Autodiscover neu** (CNAME): `autodiscover.fanclub-ticketing.de` → `autodiscover.outlook.com`

5. **Reverse-DNS (PTR)** für unsere vServer-IP **37.218.255.177**: bitte auf `server.fanclub-ticketing.de` setzen (heute `vm56458.example.com`).

Den MX-Eintrag bitte vorerst **unverändert** lassen; dazu und zu zwei weiteren Einträgen melden wir uns in Kürze noch einmal.

Vielen Dank und viele Grüße

### Ergebnis Mail 1 (geprüft 11.12.2026)

Am Nameserver des Hosters gesetzt: SPF, `MS=ms52511613`, Scaleway-DKIM (Wert identisch), DMARC, PTR (`server.fanclub-ticketing.de`). **Fehlt:** Autodiscover-CNAME, daher in Mail 2 erneut. Antwort des Hosters: Einträge gesetzt; den PTR kann der Kunde künftig selbst im Control Panel setzen, der Name muss aber in der DNS-Zone stehen. Scaleway führt die Domain seit 11.12.2026 als „Verified“ (alle Einträge gültig; den Blackhole-MX verlangt die Prüfung nicht, sie akzeptiert den vorhandenen MX). Microsoft 365: Domain am 11.12.2026 per TXT bestätigt, DKIM-Schlüssel erzeugt (Signatur noch aus).

## Mail 2 (verschickt 11.12.2026)

Betreff: Weitere DNS-Einträge für fanclub-ticketing.de

Guten Tag,

vielen Dank für die Einrichtung der ersten Einträge. Bitte setzen Sie für **fanclub-ticketing.de** (Kundennummer: _bitte eintragen_) noch folgende Einträge:

1. **MX ersetzen:** den bestehenden Eintrag `0 mail.fanclub-ticketing.de` ersetzen durch

   Priorität `0`, Ziel `fanclubticketing-de01i.mail.protection.outlook.com`

2. **Autodiscover** (CNAME, aus der letzten Mail noch offen): `autodiscover.fanclub-ticketing.de` → `autodiscover.outlook.com`

3. **DKIM Microsoft** (zwei CNAMEs):
   - `selector1._domainkey.fanclub-ticketing.de` → `selector1-fanclubticketing-de01i._domainkey.gitcon2.q-v1.dkim.mail.microsoft`
   - `selector2._domainkey.fanclub-ticketing.de` → `selector2-fanclubticketing-de01i._domainkey.gitcon2.q-v1.dkim.mail.microsoft`

Alle übrigen Einträge (SPF, DMARC, Scaleway-DKIM, `MS=…`) bitte unverändert lassen.

Vielen Dank und viele Grüße

### Ergebnis Mail 2 (geprüft 14.12.2026)

Vom Hoster als umgesetzt gemeldet, an allen drei Nameservern aber falsch (Zone `2026121403`): MX unverändert `0 mail.fanclub-ticketing.de`; `autodiscover`, `selector1._domainkey` und `selector2._domainkey` als **TXT** statt CNAME angelegt (Werte richtig). Sollwerte am 14.12.2026 im Defender-Portal abgeglichen, sie stimmen. Übrige Einträge (SPF, DMARC, Scaleway-DKIM, `MS=…`) unverändert in Ordnung, der Versand über Scaleway ist nicht betroffen. Die DKIM-Ziele bei Microsoft lösen noch nicht auf (NXDOMAIN); nach der Korrektur erneut prüfen.

## Mail 3 (Korrektur, verschickt 14.12.2026)

Betreff: Korrektur der DNS-Einträge für fanclub-ticketing.de

Guten Tag,

vielen Dank für die Umsetzung. Bei der Prüfung an Ihren Nameservern sind uns für **fanclub-ticketing.de** (Kundennummer: _bitte eintragen_) noch zwei Punkte aufgefallen:

1. **Drei Einträge wurden als TXT statt als CNAME angelegt.** Bitte die TXT-Einträge unter diesen Namen löschen und stattdessen als Typ **CNAME** anlegen:
   - `autodiscover.fanclub-ticketing.de` → `autodiscover.outlook.com`
   - `selector1._domainkey.fanclub-ticketing.de` → `selector1-fanclubticketing-de01i._domainkey.gitcon2.q-v1.dkim.mail.microsoft`
   - `selector2._domainkey.fanclub-ticketing.de` → `selector2-fanclubticketing-de01i._domainkey.gitcon2.q-v1.dkim.mail.microsoft`

2. **Der MX-Eintrag ist noch der alte.** Bitte `0 mail.fanclub-ticketing.de` löschen und ersetzen durch: Priorität `0`, Ziel `fanclubticketing-de01i.mail.protection.outlook.com`

Alle übrigen Einträge bitte unverändert lassen.

Vielen Dank und viele Grüße

### Ergebnis Mail 3 (geprüft 14.12.2026)

Zone `2026121407`, alle drei Nameserver gleich. **Richtig:** `selector1._domainkey` und `selector2._domainkey` sind jetzt CNAMEs mit den Sollwerten. **Weiter falsch:** MX unverändert `0 mail.fanclub-ticketing.de`, `autodiscover` weiterhin TXT statt CNAME. SPF, DMARC, Scaleway-DKIM und `MS=…` unverändert in Ordnung. **DKIM bei Microsoft am 14.12.2026 eingeschaltet** (Defender-Portal, Status `Valid`). Die DKIM-Ziele bei Microsoft lösten vorher nicht auf (NXDOMAIN) und waren direkt nach dem Einschalten abrufbar; Microsoft veröffentlicht die Schlüssel also erst dann.

## Mail 4 (Restkorrektur, verschickt 14.12.2026)

Betreff: fanclub-ticketing.de: zwei DNS-Einträge noch offen (MX, Autodiscover)

Guten Tag,

vielen Dank, die beiden DKIM-Einträge für **fanclub-ticketing.de** (Kundennummer: _bitte eintragen_) sind jetzt richtig. Zwei Änderungen aus unseren Mails vom 11.12. und 14.12. sind an Ihren Nameservern aber noch nicht umgesetzt (geprüft am 14.12., Zone 2026121407):

1. **MX-Eintrag ersetzen**
   - löschen: `fanclub-ticketing.de` MX `0 mail.fanclub-ticketing.de`
   - neu anlegen: `fanclub-ticketing.de` MX `0 fanclubticketing-de01i.mail.protection.outlook.com`

2. **Autodiscover: Typ ändern**
   - löschen: `autodiscover.fanclub-ticketing.de` **TXT** `autodiscover.outlook.com`
   - neu anlegen: `autodiscover.fanclub-ticketing.de` **CNAME** `autodiscover.outlook.com`

Alle übrigen Einträge bitte unverändert lassen. Falls bei Ihnen etwas gegen eine der Änderungen spricht, geben Sie uns bitte kurz Bescheid.

Vielen Dank und viele Grüße

### Ergebnis Mail 4 (geprüft 15.12.2026)

Zone `2026121503`, alle drei Nameserver sowie Cloudflare und Google gleich: MX `0 fanclubticketing-de01i.mail.protection.outlook.com`, `autodiscover` als CNAME auf `autodiscover.outlook.com`, beide DKIM-CNAMEs richtig; SPF, DMARC, Scaleway-DKIM und `MS=…` unverändert. Einrichtung im M365 Admin Center abgeschlossen, Status „Fehlerfrei“.

### Danach

- ~~DKIM im Defender-Portal (E-Mail-Authentifizierung → DKIM → `fanclub-ticketing.de`) aktivieren.~~ Eingeschaltet 14.12.2026, am 15.12.2026 stand der Schalter wieder auf „Aus“ (Ursache ungeklärt, möglicherweise der Abschluss des Domain-Assistenten am selben Tag); am 15.12.2026 um 15:14 erneut eingeschaltet und nach Neuladen geprüft. Achtung: Der Status „Valid“ heißt nur, dass die CNAMEs stimmen; ob signiert wird, zeigt allein die Spalte „Schalter“.
- Versandtest 15.12.2026, 15:10 (vor dem erneuten Einschalten): Antworten aus `info@` und `support@` kommen bei GMX an, aber im Spam. Geprüft an der Mail aus `info@`: SPF und DMARC bestanden, DKIM nur mit `d=gitcon2.onmicrosoft.com` signiert.
- Zweiter Versandtest 15.12.2026, 15:54 (`support@` → GMX): DKIM jetzt mit `d=fanclub-ticketing.de`, SPF, DKIM und DMARC bestanden, trotzdem Spam (`X-Spam-Flag: YES`, `junk:10`). Spamhaus DBL/ZEN, SURBL, URIBL und SpamCop: kein Eintrag für Domain bzw. Versand-IP. 
- Dritter Versandtest 15.12.2026, 16:13 (`support@` → GMX, normale Antwort auf eine echte Anfrage): wieder alle Prüfungen bestanden, wieder `junk:10`. Der Inhalt ist damit als Ursache unwahrscheinlich. Verdacht: neue Domain (DENIC: geändert 08.12.2026), nicht belegt. Vergleich 15.12.2026, 16:22: Auch der Login-Code von Staging (`noreply@`, Scaleway, anderer Server und Inhalt) bekommt bei bestandenem SPF, DKIM und DMARC `junk:10`. Gemeinsam ist beiden Wegen nur die Domain (und das GMX-Testpostfach). Offen: Gegenprobe an Gmail. GMX-Postmaster am 15.12.2026 per Formular angeschrieben (Beispiele: 16:22:49 `noreply@`, IP 51.159.124.109, ID `1MN4v1-1xvqYu3MKj-00J40E`; 16:13:51 `support@`, IP 52.101.83.120, ID `1MawJ1-1yFI0q1FcZ-00fsOL`), Antwort offen (`https://postmaster.gmx.net/de/kontakt`, verlangt IP, Domain und erweiterten Header; eine Allowlist gibt es dort nicht). GMX verlangt DKIM passend zur Absenderdomain, SPF allein reicht nicht (`https://postmaster.gmx.com/en/requirements-and-recommendations`).
- ~~M365 Admin Center → Domänen → `fanclub-ticketing.de`: Status „Fehlerfrei“ prüfen.~~ Erledigt 15.12.2026. Den SPF-Vorschlag von Microsoft (`v=spf1 include:spf.protection.outlook.com -all`) **nicht** übernehmen, der gemeinsame SPF enthält ihn schon.
- Seit dem MX-Wechsel (15.12.2026) landen Mails an `@fanclub-ticketing.de` bei Microsoft; ohne Postfach werden sie dort abgewiesen. Freigegebene Postfächer `info@` und `support@` am 15.12.2026 angelegt (ohne Lizenz), Vollzugriff und „Senden als“ für `grossmann@cuadrum.de`. Angelegt im Exchange Admin Center, weil der interne Kurzname `info` durch `info@cuadrum.de` belegt ist und nur dort ein eigener Alias wählbar ist (`fanclub-ticketing-info`, `fanclub-ticketing-support`).
- Empfang an beiden Adressen von GMX getestet am 15.12.2026 (beide Mails im Posteingang). Offen: Spam-Einstufung bei GMX klären; `SUPPORT_EMAIL` kann unabhängig davon umgestellt werden (braucht nur Empfang).
- Der TXT `MS=ms52511613` darf bleiben.

## Mail 5: DKIM für Amazon SES (nicht einzeln verschicken)

**Ging als Teil B in der gemeinsamen Hoster-Mail mit easyturnier.de raus** (laut Turnier-Sitzung vom Nutzer am 22.12.2026 abgeschickt; Wortlaut in `turnierplattform/docs/mail.md`, die drei Einträge dort stimmen mit unten überein). **Umgesetzt und geprüft am 23.12.2026:** alle drei CNAMEs an ns1 bis ns3 richtig (Zone `2026122303`), MX, SPF, DMARC, Autodiscover und die DKIM-Einträge von Scaleway und Microsoft unverändert in Ordnung. Von AWS am 23.12.2026 per Mail als eingerichtet bestätigt („DKIM setup SUCCESS“).

Domain-Identität `fanclub-ticketing.de` am 22.12.2026, 20:40 in Amazon SES (Konto der CUADRUM, Region Frankfurt, Easy DKIM, RSA 2048) angelegt, Status „Verifizierung ausstehend“. AWS sucht die Einträge bis zu 72 Stunden; danach ggf. in der SES-Konsole neu anstoßen.

Betreff: fanclub-ticketing.de: drei neue CNAME-Einträge

Hallo zusammen,

bitte legt für **fanclub-ticketing.de** (Kundennummer: _bitte eintragen_) noch drei neue DNS-Einträge an, alle vom Typ **CNAME** (nicht TXT):

1. `wqoyvuaqrrpufugzwdrsxhhl5xczpplv._domainkey.fanclub-ticketing.de` → `wqoyvuaqrrpufugzwdrsxhhl5xczpplv.dkim.amazonses.com`
2. `e6ja6r3hrlpkzrsrkyaiyw2tersff3ja._domainkey.fanclub-ticketing.de` → `e6ja6r3hrlpkzrsrkyaiyw2tersff3ja.dkim.amazonses.com`
3. `p3xi4fw7ncjli36nnmykp7zhgoqvr6uq._domainkey.fanclub-ticketing.de` → `p3xi4fw7ncjli36nnmykp7zhgoqvr6uq.dkim.amazonses.com`

Alle bestehenden Einträge (MX, SPF, DMARC, die vorhandenen DKIM-Einträge, Autodiscover) bitte unverändert lassen.

Gebt mir bitte kurz Bescheid, sobald die Einträge gesetzt sind.

Vielen Dank und viele Grüße

## Bewusst nicht enthalten

- **MX `10 blackhole.tem.scaleway.com.`**, den Scaleway vorschlägt: Er würde alle eingehenden Mails an `@fanclub-ticketing.de` verwerfen. Empfang läuft stattdessen über Microsoft 365 (Postfächer `info@`, `support@`). Nach dem Setzen prüfen, ob Scaleway die Domain ohne diesen MX als bestätigt führt.
- **DMARC-Berichte** (`rua`): ohne Postfach für Berichte vorerst keine. Nach dem Umstieg mit sauberen Ergebnissen auf `p=quarantine` anheben (Checkliste `docs/produktion.md`).
