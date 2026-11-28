Hallo,

deine Bestellung für die Fahrt {!! $tripTitle !!} wurde vom Vorstand von {!! $fanclubName !!} geprüft. Bitte überweise den Betrag bis {!! $dueDate !!}.

Empfänger: {!! $holder !!}
IBAN: {!! $ibanFormatted !!}
@if ($bic)
BIC: {!! $bic !!}
@endif
Betrag: {!! $amount !!}
Verwendungszweck: {!! $reference !!}
Zahlbar bis: {!! $dueDate !!}

Enthalten:
@foreach ($lines as $line)
- {!! $line !!}
@endforeach

Bitte gib als Verwendungszweck nur {!! $reference !!} an, damit die Zahlung zugeordnet werden kann. Das Geld geht direkt an den Fanclub. Den GiroCode für die Foto-Überweisung findest du in der HTML-Ansicht dieser Mail und auf deiner Bestellseite:
{!! $orderUrl !!}

{!! config('app.name') !!}
