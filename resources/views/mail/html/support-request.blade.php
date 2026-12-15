<x-mail.layout :preheader="'Supportanfrage von '.$senderName" reply-note="Antworten auf diese E-Mail gehen direkt an den Absender der Anfrage.">
    <p style="margin:0 0 14px">Neue Supportanfrage über {{ config('app.name') }}. Antworten gehen direkt an den Absender.</p>
    <x-mail.facts :rows="[
        'Von' => $senderName.' <'.$senderEmail.'>',
        'Fanclub' => $fanclubName ? $fanclubName.' (/'.$fanclubSlug.')' : null,
        'Rolle' => $roles !== '' ? $roles : null,
        'Gesendet' => $sentAt,
        'Betreff' => $subjectLine,
    ]" />
    <p style="margin:0 0 14px;white-space:pre-line">{{ $body }}</p>
</x-mail.layout>
