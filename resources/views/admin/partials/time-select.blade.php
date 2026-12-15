{{--
    Time in the 30-minute grid. Variables: $model (Alpine path), $name (null = not submitted), $times, $stored, $limited
    (mark windows that are full). The selected time is never disabled: browsers would not submit it, the server decides.
--}}
<select @if ($name) name="{{ $name }}" @endif class="input" x-model="{{ $model }}">
    <option value="">–:–</option>
    @foreach ($times as $time)
        @php($label = in_array($time, $stored, true) && ! \App\Support\TripSchedule::isAllowedTime($field, $time) ? "{$time} (bisher)" : $time)
        @if ($limited)
            <option value="{{ $time }}" :disabled="full.includes('{{ $time }}') && {{ $model }} !== '{{ $time }}'"
                    x-text="full.includes('{{ $time }}') ? '{{ $time }} (belegt)' : '{{ $label }}'">{{ $label }}</option>
        @else
            <option value="{{ $time }}">{{ $label }}</option>
        @endif
    @endforeach
</select>
