<x-mail.layout>
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0">deine Registrierung bei <b>{{ $fanclubName }}</b> wurde freigegeben. Ab sofort siehst du die Fahrten und kannst buchen, sobald die Buchung öffnet.</p>
    <x-mail.button :url="$loginUrl">Zur Anmeldung</x-mail.button>
</x-mail.layout>
