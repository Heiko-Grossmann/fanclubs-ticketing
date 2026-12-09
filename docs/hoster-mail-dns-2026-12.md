# Hoster-Mail: DNS-Einträge für `fanclub-ticketing.de` (Scaleway, Microsoft 365)

Stand: 09.12.2026, **Mail 1 verschickt am 09.12.2026**, Mail 2 offen. Zwei Mails: Microsoft zeigt MX und DKIM erst, wenn die Domain per TXT bestätigt ist (Domain am 09.12.2026 im M365 Admin Center hinzugefügt, Status „Setup unvollständig“); diese Werte sind je Tenant verschieden und lassen sich nicht vorab ableiten. Empfänger: Support von webspace-verkauf.de (DNS liegt dort, nicht in Plesk). Werte aus der Scaleway-Konsole (Transactional Email → Domain `fanclub-ticketing.de` → DNS Records). Der DKIM-Wert ist ein öffentlicher Schlüssel und darf im Repo stehen.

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

## Mail 2 (nach der Bestätigung bei Microsoft)

Sobald `MS=ms52511613` im DNS steht: im M365 Admin Center → Domänen → `fanclub-ticketing.de` → „Einrichtung starten“ → „Überprüfen“. Danach zeigt Microsoft:

- **MX** (ersetzt den heutigen `0 mail.fanclub-ticketing.de`). Zum Vergleich hat `cuadrum.de` `cuadrum-de.mail.eo.outlook.com`; den Wert für die neue Domain aus dem Admin Center übernehmen, nicht ableiten.
- **DKIM:** zwei CNAMEs `selector1._domainkey` und `selector2._domainkey` (Defender-Portal → E-Mail-Authentifizierung → DKIM), danach dort aktivieren.

Der TXT `MS=ms52511613` darf nach der Bestätigung bleiben.

## Bewusst nicht enthalten

- **MX `10 blackhole.tem.scaleway.com.`**, den Scaleway vorschlägt: Er würde alle eingehenden Mails an `@fanclub-ticketing.de` verwerfen. Empfang läuft stattdessen über Microsoft 365 (Postfächer `info@`, `support@`). Nach dem Setzen prüfen, ob Scaleway die Domain ohne diesen MX als bestätigt führt.
- **DMARC-Berichte** (`rua`): ohne Postfach für Berichte vorerst keine. Nach dem Umstieg mit sauberen Ergebnissen auf `p=quarantine` anheben (Checkliste `docs/produktion.md`).
