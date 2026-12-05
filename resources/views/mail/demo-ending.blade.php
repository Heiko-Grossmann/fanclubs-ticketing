@if ($ended)
Die Demo von {!! $fanclubName !!} ist am {{ $endsOn }} abgelaufen. Der Fanclub ist weiter nutzbar, bis du den Tarif änderst oder ihn sperrst.
@else
Die Demo von {!! $fanclubName !!} endet am {{ $endsOn }}. Zeit, mit dem Fanclub über den Tarif zu sprechen.
@endif

Fanclub öffnen: {!! $platformUrl !!}

{!! config('app.name') !!}
