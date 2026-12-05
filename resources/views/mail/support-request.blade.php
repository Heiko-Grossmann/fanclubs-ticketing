Neue Supportanfrage über {!! config('app.name') !!}. Antworten gehen direkt an den Absender.

Von: {!! $senderName !!} <{!! $senderEmail !!}>
@if ($fanclubName)
Fanclub: {!! $fanclubName !!} (/{!! $fanclubSlug !!})
@endif
@if ($roles !== '')
Rolle: {!! $roles !!}
@endif
Gesendet: {!! $sentAt !!}
Betreff: {!! $subjectLine !!}

{!! $body !!}

{!! config('app.name') !!}
