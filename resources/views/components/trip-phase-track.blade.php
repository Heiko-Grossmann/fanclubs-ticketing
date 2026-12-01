@props(['trip', 'phase', 'showAdvance' => true])
@php
    use App\Enums\BookingPhase;
    /** @var \App\Models\Trip $trip */
    $at = fn ($date) => $date->isoFormat('dd DD.MM. HH:mm').' Uhr';
    $limit = $trip->advance_limit;
    $nonMembersFrom = $trip->nonMembersFrom();

    $steps = array_values(array_filter([
        $showAdvance && $trip->hasAdvanceBooking() ? [BookingPhase::Advance, 'Vorabbuchung', 'ab '.$at($trip->advance_booking_from), "Vorstand und VIPs, max. {$limit} ".($limit === 1 ? 'Ticket' : 'Tickets')] : null,
        [BookingPhase::Members, 'Mitgliederphase', 'ab '.$at($trip->booking_from), 'Tickets nur für Mitglieder'],
        [BookingPhase::Open, 'Nichtmitglieder', $nonMembersFrom ? 'ab '.$at($nonMembersFrom) : 'nach Freigabe durch den Vorstand', 'Restplätze auch für Nichtmitglieder'],
        [BookingPhase::Closed, 'Buchungsschluss', 'ab '.$at($trip->booking_until), 'danach keine Buchung'],
    ]));

    $order = array_map(fn ($s) => $s[0], $steps);
    $current = array_search($phase, $order, true);
@endphp
<ol @class(['mt-3 grid grid-cols-2 gap-1', 'md:grid-cols-4' => count($steps) === 4, 'md:grid-cols-3' => count($steps) === 3]) aria-label="Buchungsphasen">
    @foreach ($steps as $i => [$stepPhase, $title, $when, $hint])
        @php
            $state = $current === false ? 'next' : ($i < $current ? 'past' : ($i === $current ? 'current' : 'next'));
        @endphp
        <li @class([
            'border-t-4 bg-chalk px-3 py-2 text-sm',
            'border-brand' => $state === 'past',
            'border-accent bg-accent/10' => $state === 'current',
            'border-zinc-300' => $state === 'next',
        ]) @if ($state === 'current') aria-current="step" @endif>
            <b class="block">{{ $title }}@if ($state === 'current')<span class="text-accent-ink"> · jetzt</span>@endif</b>
            <span class="text-zinc-600">{{ $when }}</span><br>
            <span class="text-zinc-600">{{ $hint }}</span>
        </li>
    @endforeach
</ol>
