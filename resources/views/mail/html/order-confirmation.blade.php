@php($what = $isFollowUp ? 'deine Nachbuchung' : ($hasRequests ? 'deine Ticketanfrage' : 'deine Bestellung'))
<x-mail.layout :preheader="'Bestellnummer '.$orderNumber.' · '.$tripTitle">
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0 0 14px">{{ $what }} für die Fahrt <b>{{ $tripTitle }}</b> ist bei {{ $fanclubName }} eingegangen.</p>
    <x-mail.facts :rows="['Bestellnummer' => $orderNumber]" />
    <x-mail.items :lines="$lines" />
    <x-mail.facts :rows="['Summe dieser Bestellung' => $total]" />

    @if ($hasRequests)
        <p style="margin:0 0 14px">Deine Ticketanfrage ist notiert. Der Vorstand vergibt die Tickets; du erhältst eine Zusage mit Zahlungsaufforderung oder eine Absage.</p>
    @endif
    @if ($hasReserved)
        <p style="margin:0 0 14px">Vorgemerkte Plätze werden mit der Zahlungsaufforderung bestätigt.</p>
    @endif
    @if ($hasWaitlist)
        <p style="margin:0 0 14px">{{ $hasReserved ? 'Einige Tickets stehen' : 'Deine Tickets stehen' }} auf der Warteliste, weil nicht genug Plätze frei waren.
            Wird ein Platz frei, rückst du in der Reihenfolge der Bestellungen automatisch nach und bekommst eine E-Mail.
            Tickets, die du nur zusammen möchtest, rücken nur gemeinsam nach. Bekommst du keinen Platz, informiert dich der Vorstand.</p>
    @endif
    <p style="margin:0">Die Bestellung ist verbindlich und nicht stornierbar. <b>Bitte noch nichts überweisen:</b> Nach der Prüfung durch den Vorstand bekommst du eine Zahlungsaufforderung mit allen Angaben.</p>
    <x-mail.button :url="$orderUrl">Bestellung ansehen</x-mail.button>
    <p style="margin:0;color:#52525b;font-size:13px">Dort kannst du auch Ticket-E-Mails ändern oder Tickets wieder abgeben.</p>
</x-mail.layout>
