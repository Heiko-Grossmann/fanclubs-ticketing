Hallo,

{!! $isFollowUp ? 'deine Nachbuchung' : ($hasRequests ? 'deine Ticketanfrage' : 'deine Bestellung') !!} für die Fahrt {!! $tripTitle !!} ist bei {!! $fanclubName !!} eingegangen.

Bestellnummer: {!! $orderNumber !!}

@foreach ($lines as $line)
- {!! $line !!}
@endforeach

Summe dieser Bestellung: {!! $total !!}

@if ($hasRequests)
Deine Ticketanfrage ist notiert. Der Vorstand vergibt die Tickets; du erhältst eine Zusage mit Zahlungsaufforderung oder eine Absage.
@endif
@if ($hasReserved)
Vorgemerkte Plätze werden mit der Zahlungsaufforderung bestätigt.
@endif
@if ($hasWaitlist)
{!! $hasReserved ? 'Einige Tickets stehen' : 'Deine Tickets stehen' !!} auf der Warteliste, weil nicht genug Plätze frei waren. Wird ein Platz frei, rückst du in der Reihenfolge der Bestellungen automatisch nach und bekommst eine E-Mail. Tickets, die du nur zusammen möchtest, rücken nur gemeinsam nach. Bekommst du keinen Platz, informiert dich der Vorstand.
@endif
Die Bestellung ist verbindlich und nicht stornierbar. Bitte noch nichts überweisen: Nach der Prüfung durch den Vorstand bekommst du eine Zahlungsaufforderung mit allen Angaben.

Deine Bestellung ansehen, Ticket-E-Mails ändern oder Tickets wieder abgeben:
{!! $orderUrl !!}

{!! config('app.name') !!}
