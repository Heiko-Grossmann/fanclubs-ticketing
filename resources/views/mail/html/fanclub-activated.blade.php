<x-mail.layout :preheader="$fanclubName.' ist freigeschaltet.'">
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0 0 14px"><b>{{ $fanclubName }}</b> ist jetzt freigeschaltet und du bist als Admin eingetragen.</p>

    <p style="margin:0">Im Admin-Bereich meldest du dich per E-Mail-Code an und richtest danach die Zwei-Faktor-Anmeldung mit einer Authenticator-App ein.</p>
    <x-mail.button :url="$adminUrl">Zum Admin-Bereich</x-mail.button>

    <p style="margin:0 0 4px">Adresse für deine Mitglieder:</p>
    <p style="margin:0 0 14px"><a href="{{ $fanclubUrl }}" style="color:#9e0b26">{{ $fanclubUrl }}</a></p>

    <p style="margin:0;color:#52525b">Tipp: Trage mindestens einen zweiten Admin ein, damit der Fanclub bei Abwesenheit handlungsfähig bleibt.</p>
</x-mail.layout>
