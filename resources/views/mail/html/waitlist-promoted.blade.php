<x-mail.layout :preheader="'Deine Tickets für '.$tripTitle.' sind nachgerückt.'">
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0 0 14px">gute Nachricht: Für die Fahrt <b>{{ $tripTitle }}</b> sind Plätze frei geworden. Deine Tickets sind von der Warteliste nachgerückt und jetzt vorgemerkt.</p>
    <x-mail.facts :rows="['Bestellnummer' => $orderNumber]" />
    <x-mail.items :lines="$lines" />
    <p style="margin:0">Die vorgemerkten Plätze werden mit der Zahlungsaufforderung bestätigt. <b>Bitte noch nichts überweisen:</b> Nach der Prüfung durch den Vorstand von {{ $fanclubName }} bekommst du eine Zahlungsaufforderung mit allen Angaben.</p>
    <x-mail.button :url="$orderUrl">Bestellung ansehen</x-mail.button>
</x-mail.layout>
