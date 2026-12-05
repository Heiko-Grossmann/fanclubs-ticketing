@props(['selected'])
@php
    $schemes = \App\Support\ColorSchemes::all();
    $current = old('color_scheme', $selected);
    if (! array_key_exists($current, $schemes)) {
        $current = \App\Support\ColorSchemes::defaultKey();
    }
    $preview = fn (string $key) => \Illuminate\Support\Arr::only($schemes[$key], ['primary', 'accent', 'on_accent', 'accent_ink']);
@endphp
{{-- Native select (works well on phones) plus a live preview of the chosen scheme. --}}
<div class="grid max-w-md gap-2" x-data="{ key: @js($current), schemes: @js(collect($schemes)->keys()->mapWithKeys(fn ($k) => [$k => $preview($k)])) }">
    <label class="label">
        Farbschema
        <select name="color_scheme" class="input" x-model="key">
            @foreach ($schemes as $key => $scheme)
                <option value="{{ $key }}" @selected($current === $key)>{{ $scheme['label'] }}</option>
            @endforeach
        </select>
    </label>
    @php $s = $preview($current); @endphp
    <div class="overflow-hidden rounded-lg border border-zinc-300" aria-hidden="true">
        <div class="px-3 py-2 text-sm font-semibold text-white" style="background: {{ $s['primary'] }}" :style="{ background: schemes[key].primary }">Vorschau Kopfzeile</div>
        <div class="flex flex-wrap items-center gap-3 bg-white px-3 py-2">
            <span class="rounded px-3 py-1 text-sm font-semibold" style="background: {{ $s['accent'] }}; color: {{ $s['on_accent'] }}"
                  :style="{ background: schemes[key].accent, color: schemes[key].on_accent }">Buchen</span>
            <span class="text-sm font-bold" style="color: {{ $s['accent_ink'] }}" :style="{ color: schemes[key].accent_ink }">Akzent als Text</span>
        </div>
    </div>
    <x-field-error name="color_scheme" />
</div>
