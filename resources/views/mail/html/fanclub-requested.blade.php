<x-mail.layout>
    <p style="margin:0 0 14px">Neue Zugangsanfrage für die Plattform:</p>
    <x-mail.facts :rows="['Fanclub' => $fanclubName, 'Kontakt' => $contactName]" />
    <x-mail.button :url="$platformUrl">Zur Plattformverwaltung</x-mail.button>
</x-mail.layout>
