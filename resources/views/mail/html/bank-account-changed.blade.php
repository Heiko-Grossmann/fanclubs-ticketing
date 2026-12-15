<x-mail.layout :preheader="'Die Bankverbindung von '.$fanclubName.' wurde geändert.'">
    <p style="margin:0 0 14px">Hallo,</p>
    <p style="margin:0 0 14px">die Bankverbindung von <b>{{ $fanclubName }}</b> für Zahlungsaufforderungen wurde geändert.</p>
    <x-mail.facts :rows="[
        'Bisher' => $oldAccount ?? 'keine',
        'Neu' => $newAccount ?? 'keine (Zahlungsaufforderungen nicht möglich)',
        'Geändert von' => $changedBy,
        'Am' => $changedAt.' Uhr',
    ]" />
    <p style="margin:0 0 14px">Ab sofort gehen alle neuen Zahlungsaufforderungen samt GiroCode an das neue Konto.</p>
    <p style="margin:0;padding:10px 14px;background:#fef3c7;border-radius:8px">
        <b>Warst du das nicht oder ist dir die Änderung unbekannt?</b> Prüfe sofort die Bankverbindung, versende keine
        Zahlungsaufforderungen und melde dich bei uns ({{ config('platform.support_email') ?: config('legal.contact_email') }}).
    </p>
    <x-mail.button :url="$settingsUrl">Bankverbindung prüfen</x-mail.button>
    <p style="margin:0;color:#52525b;font-size:13px">Diese Nachricht geht an alle Admins des Fanclubs und an seine Kontaktadressen.</p>
</x-mail.layout>
