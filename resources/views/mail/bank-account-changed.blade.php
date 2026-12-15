Hallo,

die Bankverbindung von {!! $fanclubName !!} für Zahlungsaufforderungen wurde geändert.

Bisher: {!! $oldAccount ?? 'keine' !!}
Neu:    {!! $newAccount ?? 'keine (Zahlungsaufforderungen nicht möglich)' !!}

Geändert von {!! $changedBy !!} am {!! $changedAt !!} Uhr.

Ab sofort gehen alle neuen Zahlungsaufforderungen samt GiroCode an das neue Konto.

Warst du das nicht oder ist dir die Änderung unbekannt? Prüfe sofort die Bankverbindung, versende keine Zahlungsaufforderungen und melde dich bei uns ({!! config('platform.support_email') ?: config('legal.contact_email') !!}):
{!! $settingsUrl !!}

Diese Nachricht geht an alle Admins des Fanclubs und an seine Kontaktadressen.

{!! config('app.name') !!}
