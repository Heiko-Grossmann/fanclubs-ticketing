<x-mail.layout :preheader="'Bitte überweise '.$amount.' bis '.$dueDate.'.'">
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0">deine Bestellung für die Fahrt <b>{{ $tripTitle }}</b> wurde vom Vorstand von {{ $fanclubName }} geprüft. Bitte überweise den Betrag bis <b>{{ $dueDate }}</b>.</p>

    <x-mail.facts :rows="[
        'Empfänger' => $holder,
        'IBAN' => $ibanFormatted,
        'BIC' => $bic ?: null,
        'Betrag' => $amount,
        'Verwendungszweck' => $reference,
        'Zahlbar bis' => $dueDate,
    ]" />

    <p style="margin:0 0 4px"><b>GiroCode</b> – mit der Foto-Überweisung deiner Banking-App scannen:</p>
    <img src="{{ $message->embedData($giroCodePng, "GiroCode-{$reference}.png", 'image/png') }}" alt="GiroCode für {{ $amount }} an {{ $holder }}" width="200" height="200" style="display:block;width:200px;height:200px">

    <p style="margin:16px 0 0">Enthalten:</p>
    <x-mail.items :lines="$lines" />

    <p style="margin:0">Bitte gib als Verwendungszweck nur <b>{{ $reference }}</b> an, damit die Zahlung zugeordnet werden kann. Das Geld geht direkt an den Fanclub.</p>
    <x-mail.button :url="$orderUrl">Bestellung ansehen</x-mail.button>
</x-mail.layout>
