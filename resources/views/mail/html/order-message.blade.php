<x-mail.layout>
    <p style="margin:0 0 14px;white-space:pre-line">{{ $body }}</p>
    <p style="margin:0;padding-top:12px;border-top:1px solid #e4e4e7;color:#52525b;font-size:13px">
        Nachricht des Vorstands von {{ $fanclubName }} zu deiner Bestellung {{ $orderNumber }} (Fahrt {{ $tripTitle }}).
    </p>
    <x-mail.button :url="$orderUrl">Bestellung ansehen</x-mail.button>
</x-mail.layout>
