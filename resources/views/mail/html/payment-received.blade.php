<x-mail.layout :preheader="'Zahlung für '.$orderNumber.' eingegangen.'">
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0 0 14px">deine Zahlung von <b>{{ $amount }}</b> für die Bestellung {{ $orderNumber }} (Fahrt {{ $tripTitle }}) ist bei {{ $fanclubName }} eingegangen. Danke!</p>
    <p style="margin:0">Die Tickets werden dir vom Verein per E-Mail an die angegebenen Ticket-Adressen zugewiesen.</p>
    <x-mail.button :url="$orderUrl">Bestellung ansehen</x-mail.button>
</x-mail.layout>
