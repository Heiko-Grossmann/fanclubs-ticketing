<x-mail.layout :preheader="$fanclubName.' vergibt Auswärtsfahrten jetzt über '.config('app.name').'.'">
    <p style="margin:0 0 14px">Hallo {{ $firstName }},</p>
    <p style="margin:0 0 14px"><b>{{ $fanclubName }}</b> vergibt Auswärtsfahrten mit Ticket und Busplatz ab sofort über {{ config('app.name') }}.</p>
    <p style="margin:0">Du stehst auf der Mitgliederliste und bist bereits freigeschaltet. Melde dich einfach mit dieser E-Mail-Adresse an; du bekommst dann einen Code per E-Mail, ein Passwort brauchst du nicht.</p>
    <x-mail.button :url="$fanclubUrl">Zur Fanclub-Seite</x-mail.button>
    <p style="margin:0 0 14px">Tipp: Melde dich schon vor dem Buchungsstart an und wähle „Gerät merken“. Dann bleibst du 30 Tage angemeldet und verlierst keine Zeit, wenn die Buchung öffnet.</p>
    <p style="margin:0;color:#52525b;font-size:13px">Du hast diese E-Mail bekommen, weil der Fanclub deine Adresse in seiner Mitgliederliste hinterlegt hat.
        <a href="{{ $privacyUrl }}" style="color:#52525b">Informationen zum Datenschutz</a></p>
</x-mail.layout>
