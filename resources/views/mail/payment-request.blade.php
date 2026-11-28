<!DOCTYPE html>
<html lang="de">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px;background:#f4f1f1;font-family:Arial,Helvetica,sans-serif;color:#18181b;font-size:15px;line-height:1.5">
<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px">
    <p>Hallo,</p>
    <p>deine Bestellung für die Fahrt <b>{{ $tripTitle }}</b> wurde vom Vorstand von {{ $fanclubName }} geprüft. Bitte überweise den Betrag bis <b>{{ $dueDate }}</b>.</p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:16px 0">
        <tr><td style="padding:4px 12px 4px 0;color:#52525b">Empfänger</td><td style="padding:4px 0"><b>{{ $holder }}</b></td></tr>
        <tr><td style="padding:4px 12px 4px 0;color:#52525b">IBAN</td><td style="padding:4px 0;font-family:monospace"><b>{{ $ibanFormatted }}</b></td></tr>
        @if ($bic)
            <tr><td style="padding:4px 12px 4px 0;color:#52525b">BIC</td><td style="padding:4px 0;font-family:monospace">{{ $bic }}</td></tr>
        @endif
        <tr><td style="padding:4px 12px 4px 0;color:#52525b">Betrag</td><td style="padding:4px 0"><b>{{ $amount }}</b></td></tr>
        <tr><td style="padding:4px 12px 4px 0;color:#52525b">Verwendungszweck</td><td style="padding:4px 0;font-family:monospace"><b>{{ $reference }}</b></td></tr>
        <tr><td style="padding:4px 12px 4px 0;color:#52525b">Zahlbar bis</td><td style="padding:4px 0">{{ $dueDate }}</td></tr>
    </table>

    <p style="margin-bottom:4px"><b>GiroCode</b> – mit der Foto-Überweisung deiner Banking-App scannen:</p>
    <img src="{{ $message->embedData($giroCodePng, "GiroCode-{$reference}.png", 'image/png') }}" alt="GiroCode für {{ $amount }} an {{ $holder }}" width="200" height="200" style="display:block;width:200px;height:200px">

    <p style="margin-top:16px">Enthalten:</p>
    <ul style="padding-left:20px">
        @foreach ($lines as $line)
            <li>{{ $line }}</li>
        @endforeach
    </ul>

    <p>Bitte gib als Verwendungszweck nur <b>{{ $reference }}</b> an, damit die Zahlung zugeordnet werden kann. Das Geld geht direkt an den Fanclub.</p>
    <p><a href="{{ $orderUrl }}" style="color:#9e0b26">Deine Bestellung ansehen</a></p>
    <p style="color:#52525b;font-size:13px">{{ config('app.name') }}</p>
</div>
</body>
</html>
