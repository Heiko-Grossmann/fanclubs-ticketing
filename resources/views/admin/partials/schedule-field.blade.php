{{--
    One booking date: mode select plus absolute date/time or "X days before the match at HH:MM".
    Times are selected in the 30-minute grid (TripSchedule::times()); stored times off the grid stay selectable.
    Expects in the surrounding x-data: sched[field] = {mode, date, clock, days, time} and preview(field) (with $withDate).
    For the booking start of the members (with $withDate) also full (list of full windows "HH:MM") and loadFull().
    Variables: $field, $def (TripSchedule::FIELDS entry), $schedule (stored state), $withDate (offer the absolute date mode).
--}}
@php
    use App\Support\TripSchedule;
    $withDate ??= true;
    $stored = array_filter([$schedule[$field]['time'], substr($schedule[$field]['at'], 11, 5)]);
    $times = TripSchedule::times($field, $stored);
    $limited = $withDate && $field === 'booking_from';
@endphp
<fieldset class="grid gap-3 rounded-xl border border-zinc-200 p-3 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)] sm:items-start"
          @if ($limited) x-effect="loadFull(startDay())" @endif>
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
            <div class="flex flex-wrap items-end gap-2" x-show="sched.{{ $field }}.mode === 'date'">
                <input type="hidden" name="{{ $field }}"
                       :value="sched.{{ $field }}.date || sched.{{ $field }}.clock ? sched.{{ $field }}.date + 'T' + sched.{{ $field }}.clock : ''">
                <label class="label w-44">
                    Datum
                    <input type="date" class="input" x-model="sched.{{ $field }}.date">
                </label>
                <label class="label w-40">
                    Uhrzeit
                    @include('admin.partials.time-select', ['model' => "sched.{$field}.clock", 'name' => null])
                </label>
            </div>
        @endif

        <div class="flex flex-wrap items-end gap-2" x-show="sched.{{ $field }}.mode === 'relative'">
            <label class="label w-28">
                Tage vorher
                <input type="number" name="{{ $field }}_days" class="input" min="0" max="{{ TripSchedule::MAX_DAYS }}" inputmode="numeric" x-model="sched.{{ $field }}.days">
            </label>
            <label class="label w-40">
                Uhrzeit
                @include('admin.partials.time-select', ['model' => "sched.{$field}.time", 'name' => "{$field}_time"])
            </label>
            @if ($withDate)
                <span class="pb-3 text-sm text-zinc-600" x-text="preview('{{ $field }}')"></span>
            @endif
        </div>

        @if ($limited)
            <p class="text-sm text-zinc-600" x-show="full.length" x-cloak>
                Zeiten mit „belegt“ sind nicht wählbar, weil dann schon zu viele andere Buchungen starten.
            </p>
        @endif

        <x-field-error :name="$field" />
        <x-field-error :name="$field.'_days'" />
        <x-field-error :name="$field.'_time'" />
    </div>
</fieldset>
