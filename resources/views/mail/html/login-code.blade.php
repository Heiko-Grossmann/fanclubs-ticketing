<x-mail.layout :preheader="'Dein Anmeldecode: '.$code">
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0 0 14px">dein Anmeldecode für {{ $contextName }} lautet:</p>
    <p style="margin:0 0 14px;font-family:'Courier New',monospace;font-size:30px;font-weight:bold;letter-spacing:6px">{{ $code }}</p>
    <p style="margin:0 0 14px">Der Code ist {{ $ttlMinutes }} Minuten gültig und kann nur einmal verwendet werden.</p>
    <p style="margin:0;color:#52525b">Du hast keinen Code angefordert? Dann kannst du diese Mail ignorieren. Gib den Code niemals an andere weiter.</p>
</x-mail.layout>
