<x-mail.layout :preheader="$fanclubName.': Demo '.($ended ? 'beendet' : 'endet am '.$endsOn)">
    <p style="margin:0 0 14px">
        @if ($ended)
            Die Demo von <b>{{ $fanclubName }}</b> ist am {{ $endsOn }} abgelaufen. Der Fanclub ist weiter nutzbar, bis du den Tarif änderst oder ihn sperrst.
        @else
            Die Demo von <b>{{ $fanclubName }}</b> endet am {{ $endsOn }}. Zeit, mit dem Fanclub über den Tarif zu sprechen.
        @endif
    </p>
    <x-mail.button :url="$platformUrl">Fanclub öffnen</x-mail.button>
</x-mail.layout>
