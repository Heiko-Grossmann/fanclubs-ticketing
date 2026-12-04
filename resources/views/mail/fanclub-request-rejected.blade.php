Hallo {!! $firstName !!},

danke für deine Anfrage für {!! $fanclubName !!}. Leider können wir den Zugang nicht freischalten.
@if ($reason)

Begründung:
{!! $reason !!}
@endif

Deine Angaben zur Anfrage haben wir gelöscht. Bei Fragen erreichst du uns unter {!! config('legal.operator.email') !!}.

{!! config('app.name') !!}
