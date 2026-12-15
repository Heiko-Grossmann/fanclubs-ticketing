@props(['preheader' => null, 'replyNote' => null])
{{--
| HTML part of all mails (the plain text part stays in resources/views/mail/*.blade.php).
| Table layout with inline styles for Outlook and webmail; no external images, fonts or trackers.
| Everything is escaped: names and free texts come from users.
--}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ config('app.name') }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f1f1;font-family:Arial,Helvetica,sans-serif;color:#18181b;font-size:15px;line-height:1.55">
@if ($preheader)
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all">{{ $preheader }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f1f1">
    <tr>
        <td align="center" style="padding:24px 12px">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px">
                <tr>
                    <td style="background:#9e0b26;border-radius:12px 12px 0 0;padding:16px 24px;color:#ffffff;font-size:18px;font-weight:bold">
                        {{ config('app.name') }}
                    </td>
                </tr>
                <tr>
                    <td style="background:#ffffff;border-radius:0 0 12px 12px;padding:24px">
                        {{ $slot }}
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 24px;color:#71717a;font-size:12px;line-height:1.5">
                        @if ($replyNote)
                            {{ $replyNote }}<br>
                        @elseif (config('mail.reply_to.address'))
                            Diese E-Mail wurde automatisch versendet. Antworten gehen an den Support der Plattform, Fragen zu Fahrten und Tickets beantwortet dein Fanclub.<br>
                        @else
                            Diese E-Mail wurde automatisch versendet, Antworten an diese Adresse werden nicht gelesen.<br>
                        @endif
                        {{ config('legal.operator.name') }} · {{ config('legal.operator.street') }} · {{ config('legal.operator.city') }} ·
                        <a href="{{ url('/impressum') }}" style="color:#71717a">Impressum</a> ·
                        <a href="{{ url('/datenschutz') }}" style="color:#71717a">Datenschutz</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
