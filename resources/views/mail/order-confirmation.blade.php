Hallo,

{!! $isFollowUp ? 'deine Nachbuchung' : 'deine Bestellung' !!} für die Fahrt {!! $tripTitle !!} ist bei {!! $fanclubName !!} eingegangen.

Bestellnummer: {!! $orderNumber !!}

@foreach ($lines as $line)
- {!! $line !!}
@endforeach

Summe dieser Buchung: {!! $total !!}

@if ($hasRequests)
Bei Wunschbuchung teilt der Vorstand die Tickets zu. Du bekommst Bescheid, sobald über deinen Wunsch entschieden ist.
@endif
@if ($hasWaitlist)
Einige Tickets stehen auf der Warteliste, weil die Kategorie ausgebucht ist. Wird ein Platz frei, rückst du nach.
@endif
Die Bestellung ist verbindlich und nicht stornierbar. Bitte noch nichts überweisen: Nach der Prüfung durch den Vorstand bekommst du eine Zahlungsaufforderung mit allen Angaben.

Deine Bestellung ansehen, Ticket-E-Mails ändern oder Tickets wieder abgeben:
{!! $orderUrl !!}

{!! config('app.name') !!}
