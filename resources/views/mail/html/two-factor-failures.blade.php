<x-mail.layout>
    <p style="margin:0 0 14px">Hallo{{ $name ? ' '.$name : '' }},</p>
    <p style="margin:0 0 14px">bei der Anmeldung mit deinem Konto wurde <b>{{ $failures }}-mal</b> ein falscher Code aus der Authenticator-App eingegeben (zuletzt am {{ $at }} Uhr). Nach weiteren Fehlversuchen wird die Anmeldung für eine Stunde gesperrt.</p>
    <p style="margin:0 0 14px">Warst du das, etwa wegen einer falsch gehenden Uhr auf dem Smartphone? Dann ist alles in Ordnung.</p>
    <p style="margin:0;padding:10px 14px;background:#fef3c7;border-radius:8px">
        <b>Warst du das nicht?</b> Wer bis zu diesem Schritt kommt, hatte bereits einen Anmeldecode aus deinem E-Mail-Postfach.
        Ändere bitte sofort das Passwort deines E-Mail-Postfachs, prüfe dort Weiterleitungen und melde dich bei uns
        ({{ config('platform.support_email') ?: config('legal.contact_email') }}).
    </p>
</x-mail.layout>
