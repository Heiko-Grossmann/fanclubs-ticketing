{{--
    One booking date: mode select plus absolute date/time or "X days before the match at HH:MM".
    Expects in the surrounding x-data: sched[field] = {mode, at, days, time} and preview(field) (with $withDate).
    Variables: $field, $def (TripSchedule::FIELDS entry), $withDate (offer the absolute date mode).
--}}
@php
    use App\Support\TripSchedule;
    $withDate ??= true;
@endphp
<fieldset class="grid gap-3 rounded-xl border border-zinc-200 p-3 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)] sm:items-start">
    <label class="label">
        <span class="font-semibold text-zinc-900">{{ $def['label'] }}</span>
        <select name="{{ $field }}_mode" class="input" x-model="sched.{{ $field }}.mode">
            @if ($def['none'] !== null)
                <option value="{{ TripSchedule::MODE_NONE }}">{{ $def['none'] }}</option>
            @elseif (! $withDate)
                <option value="{{ TripSchedule::MODE_NONE }}">Keine Vorgabe</option>
            @endif
            @if ($withDate)
                <option value="{{ TripSchedule::MODE_DATE }}">Datum und Uhrzeit</option>
            @endif
            <option value="{{ TripSchedule::MODE_RELATIVE }}">Tage vor dem Spiel</option>
        </select>
        <x-field-error :name="$field.'_mode'" />
    </label>

    <div class="grid gap-1">
        @if ($withDate)
            <label class="label" x-show="sched.{{ $field }}.mode === 'date'">
                Datum und Uhrzeit
                <input type="datetime-local" name="{{ $field }}" class="input max-w-xs" x-model="sched.{{ $field }}.at">
            </label>
        @endif

        <div class="flex flex-wrap items-end gap-2" x-show="sched.{{ $field }}.mode === 'relative'">
            <label class="label w-28">
                Tage vorher
                <input type="number" name="{{ $field }}_days" class="input" min="0" max="{{ TripSchedule::MAX_DAYS }}" inputmode="numeric" x-model="sched.{{ $field }}.days">
            </label>
            <label class="label w-32">
                Uhrzeit
                <input type="time" name="{{ $field }}_time" class="input" x-model="sched.{{ $field }}.time">
            </label>
            @if ($withDate)
                <span class="pb-3 text-sm text-zinc-600" x-text="preview('{{ $field }}')"></span>
            @endif
        </div>

        <x-field-error :name="$field" />
        <x-field-error :name="$field.'_days'" />
        <x-field-error :name="$field.'_time'" />
    </div>
</fieldset>
