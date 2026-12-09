# Hoster-Mail: DNS-Einträge für `fanclub-ticketing.de` (Scaleway)

Stand: 09.12.2026, Entwurf, noch nicht verschickt. Empfänger: Support von webspace-verkauf.de (DNS liegt dort, nicht in Plesk). Werte aus der Scaleway-Konsole (Transactional Email → Domain `fanclub-ticketing.de` → DNS Records). Der DKIM-Wert ist ein öffentlicher Schlüssel und darf im Repo stehen.

Stand der Zone vorher (geprüft 09.12.2026): MX `0 mail.fanclub-ticketing.de` (zeigt auf den vServer), TXT `v=spf1 a mx  -all`, kein DMARC, kein DKIM.

## Text der Mail

Betreff: DNS-Einträge für fanclub-ticketing.de

Guten Tag,

bitte setzen Sie für die Domain **fanclub-ticketing.de** (Kundennummer: _bitte eintragen_) folgende DNS-Einträge:

1. **SPF ändern** (TXT auf `fanclub-ticketing.de`): den bestehenden Eintrag `v=spf1 a mx  -all` ersetzen durch

   `v=spf1 a mx include:_spf.tem.scaleway.com -all`

2. **DKIM neu** (TXT), Name `a4838a46-763d-4e4e-8419-74ab031a2804._domainkey.fanclub-ticketing.de`, Wert (eine Zeile; falls Ihr System mehr als 255 Zeichen nicht in einem Stück annimmt, bitte in mehrere Zeichenketten aufteilen):

   `v=DKIM1; h=sha256; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA3akA/BHtxXRkoSUwJTImunSxklOnOr7pHrLNlfaE9PP/6nKiJ3kpTJH9bhZ69IclsJRePRaaBQKmmM3PC3ZSmjo0ZGz8val1717Nf5cRi1cjleYj3C6ApVBQSZwKFvcV78tdO6LY5jHkNIQbPxrKPAp/JamODwFMovaN5IJxXe7G41cBleYuuXMbnBuo7kKArR2K2J2/SVT09Eplg8a3FXg8JpnzXNxVPksCsehDJLFAPBPnjW/N3JHpI7RZPDoLl9yGqidI2ynqG4k/XOAVfT1DwBxCkHPJQD3rD/wgP+GwmtfYnRi2BrroPMHHaa1uUunpY/mmSZmgAKKOlAE5gQIDAQAB`

3. **DMARC neu** (TXT), Name `_dmarc.fanclub-ticketing.de`, Wert:

   `v=DMARC1; p=none`

4. **Reverse-DNS (PTR)** für unsere vServer-IP **37.218.255.177**: bitte auf `server.fanclub-ticketing.de` setzen (heute `vm56458.example.com`).

Den MX-Eintrag bitte vorerst **unverändert** lassen.

Vielen Dank und viele Grüße

## Bewusst nicht enthalten

- **MX `10 blackhole.tem.scaleway.com.`**, den Scaleway vorschlägt: Er würde alle eingehenden Mails an `@fanclub-ticketing.de` verwerfen. Geplant sind dort aber Postfächer `info@` und `support@` über Microsoft 365; dann kommt der MX von Microsoft. Bis dahin bleibt der MX auf dem vServer (Mail-Dienst für die Domain ist in Plesk aus, Mails werden abgewiesen statt verschluckt). Nach dem Setzen prüfen, ob Scaleway die Domain ohne diesen MX als bestätigt führt.
- **Microsoft 365** (Bestätigungs-TXT, MX, Autodiscover, DKIM, SPF-`include:spf.protection.outlook.com`): erst, wenn die Postfächer eingerichtet werden; dann eigene Mail und SPF um `include:spf.protection.outlook.com` erweitern.
- **DMARC-Berichte** (`rua`): ohne Postfach für Berichte vorerst keine. Nach dem Umstieg mit sauberen Ergebnissen auf `p=quarantine` anheben (Checkliste `docs/produktion.md`).
