@if ($full)
{!! $fanclubName !!} hat alle Zugänge seines Tarifs belegt. Neue Registrierungen und die automatische Freischaltung über die Mitgliederliste sind gesperrt, bis Zugänge frei werden oder der Tarif erweitert wird. Bestehende Zugänge sind nicht betroffen.
@else
{!! $fanclubName !!} hat {{ $used }} von {{ $limit }} Zugängen seines Tarifs belegt. Sind alle belegt, können sich keine neuen Personen mehr registrieren.
@endif

@if ($tariff !== '')
Tarif: {!! $tariff !!}
@endif
Belegt: {{ $used }} von {{ $limit }}

Mehr Zugänge: bitte beim Plattform-Betreiber melden. Gesperrte und abgelehnte Zugänge zählen nicht mit.

{!! config('app.name') !!}
