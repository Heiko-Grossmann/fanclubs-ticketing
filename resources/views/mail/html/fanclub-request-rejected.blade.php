<x-mail.layout>
    <p style="margin:0 0 14px">Hallo {{ $firstName }},</p>
    <p style="margin:0 0 14px">danke für deine Anfrage für <b>{{ $fanclubName }}</b>. Leider können wir den Zugang nicht freischalten.</p>
    @if ($reason)
        <p style="margin:0 0 4px">Begründung:</p>
        <p style="margin:0 0 14px;padding:10px 14px;background:#f4f1f1;border-radius:8px;white-space:pre-line">{{ $reason }}</p>
    @endif
    <p style="margin:0">Deine Angaben zur Anfrage haben wir gelöscht. Bei Fragen erreichst du uns unter {{ config('legal.operator.email') }}.</p>
</x-mail.layout>
