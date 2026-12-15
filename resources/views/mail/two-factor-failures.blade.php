Hallo{!! $name ? ' '.$name : '' !!},

bei der Anmeldung mit deinem Konto wurde {{ $failures }}-mal ein falscher Code aus der Authenticator-App eingegeben (zuletzt am {!! $at !!} Uhr). Nach weiteren Fehlversuchen wird die Anmeldung für eine Stunde gesperrt.

Warst du das, etwa wegen einer falsch gehenden Uhr auf dem Smartphone? Dann ist alles in Ordnung.

Warst du das nicht? Wer bis zu diesem Schritt kommt, hatte bereits einen Anmeldecode aus deinem E-Mail-Postfach. Ändere bitte sofort das Passwort deines E-Mail-Postfachs, prüfe dort Weiterleitungen und melde dich bei uns ({!! config('platform.support_email') ?: config('legal.contact_email') !!}).

{!! config('app.name') !!}
