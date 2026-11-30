@props(['selected'])
{{-- Radio cards with a small preview of each scheme (header bar + primary button). --}}
<fieldset class="grid gap-2">
    <legend class="text-sm text-zinc-600">Farbschema</legend>
    <div class="grid gap-2 sm:grid-cols-2">
        @foreach (\App\Support\ColorSchemes::all() as $key => $scheme)
            <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-zinc-300 p-2 has-checked:border-zinc-900 has-checked:ring-1 has-checked:ring-zinc-900">
                <input type="radio" name="color_scheme" value="{{ $key }}" @checked(old('color_scheme', $selected) === $key) class="size-4">
                <span class="grid flex-1 gap-1">
                    <span class="text-sm font-semibold text-zinc-900">{{ $scheme['label'] }}</span>
                    <span class="flex items-center gap-1.5" aria-hidden="true">
                        <span class="h-6 w-14 rounded" style="background: {{ $scheme['primary'] }}"></span>
                        <span class="rounded px-2 py-0.5 text-xs font-semibold" style="background: {{ $scheme['accent'] }}; color: {{ $scheme['on_accent'] }}">Buchen</span>
                        <span class="text-xs font-bold" style="color: {{ $scheme['accent_ink'] }}">Akzent</span>
                    </span>
                </span>
            </label>
        @endforeach
    </div>
    <x-field-error name="color_scheme" />
</fieldset>
