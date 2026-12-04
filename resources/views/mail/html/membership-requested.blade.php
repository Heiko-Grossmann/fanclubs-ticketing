<x-mail.layout>
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0"><b>{{ $memberName }}</b> hat sich bei {{ $fanclubName }} registriert und wartet auf Freigabe.</p>
    <x-mail.button :url="$adminUrl">Zur Mitgliederverwaltung</x-mail.button>
</x-mail.layout>
