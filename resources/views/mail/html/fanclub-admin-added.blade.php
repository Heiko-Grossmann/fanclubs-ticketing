<x-mail.layout>
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0 0 14px">du bist jetzt als Admin von <b>{{ $fanclubName }}</b> eingetragen.</p>
    <p style="margin:0">Im Admin-Bereich meldest du dich per E-Mail-Code an und richtest, falls noch nicht geschehen, die Zwei-Faktor-Anmeldung mit einer Authenticator-App ein.</p>
    <x-mail.button :url="$adminUrl">Zum Admin-Bereich</x-mail.button>
    <p style="margin:0;color:#52525b">Falls du damit nicht gerechnet hast, melde dich bitte beim Betreiber der Plattform ({{ config('legal.operator.email') }}).</p>
</x-mail.layout>
