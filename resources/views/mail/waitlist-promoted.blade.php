Hallo,

gute Nachricht: Für die Fahrt {!! $tripTitle !!} sind Plätze frei geworden. Deine Tickets sind von der Warteliste nachgerückt und jetzt vorgemerkt.

Bestellnummer: {!! $orderNumber !!}

@foreach ($lines as $line)
- {!! $line !!}
@endforeach

Die vorgemerkten Plätze werden mit der Zahlungsaufforderung bestätigt. Bitte noch nichts überweisen: Nach der Prüfung durch den Vorstand von {!! $fanclubName !!} bekommst du eine Zahlungsaufforderung mit allen Angaben.

Deine Bestellung ansehen:
{!! $orderUrl !!}

{!! config('app.name') !!}
