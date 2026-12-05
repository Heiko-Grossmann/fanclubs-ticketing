<x-mail.layout :preheader="$fanclubName.': '.$used.' von '.$limit.' Zugängen belegt'">
    <p style="margin:0 0 14px">
        @if ($full)
            <b>{{ $fanclubName }}</b> hat alle Zugänge seines Tarifs belegt. Neue Registrierungen und die automatische Freischaltung über die Mitgliederliste sind gesperrt, bis Zugänge frei werden oder der Tarif erweitert wird. Bestehende Zugänge sind nicht betroffen.
        @else
            <b>{{ $fanclubName }}</b> hat {{ $used }} von {{ $limit }} Zugängen seines Tarifs belegt. Sind alle belegt, können sich keine neuen Personen mehr registrieren.
        @endif
    </p>
    <x-mail.facts :rows="['Tarif' => $tariff !== '' ? $tariff : null, 'Belegt' => $used.' von '.$limit]" />
    <p style="margin:0">Mehr Zugänge: bitte beim Plattform-Betreiber melden. Gesperrte und abgelehnte Zugänge zählen nicht mit.</p>
</x-mail.layout>
