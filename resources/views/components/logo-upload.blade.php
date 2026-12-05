@props(['fanclub'])
@php $logoUrl = \App\Support\FanclubLogo::url($fanclub); @endphp
{{-- Fields only; they submit the separate forms from <x-logo-upload-forms> via the form attribute,
     so they can sit inside a bigger settings form. --}}
<div class="grid max-w-md gap-3">
    <span class="text-sm text-zinc-600">Logo</span>
    <div class="flex items-center gap-4">
        @if ($logoUrl)
            <img src="{{ $logoUrl }}" alt="Aktuelles Logo" class="h-16 w-auto max-w-40 rounded-md border border-zinc-200 bg-white object-contain p-1">
            <button type="submit" form="logo-delete-form" class="btn btn-sm">Logo entfernen</button>
        @else
            <span class="text-sm text-zinc-600">Noch kein Logo. Es erscheint klein in der Kopfzeile und größer auf der Anmeldeseite.</span>
        @endif
    </div>
    <label class="label">
        {{ $logoUrl ? 'Neues Logo hochladen' : 'Logo hochladen' }} (PNG oder JPG, höchstens 1 MB)
        <input type="file" name="logo" form="logo-form" accept="image/png,image/jpeg" class="input py-1.5">
    </label>
    <x-field-error name="logo" />
    <label class="flex items-start gap-2 text-sm">
        <input type="checkbox" name="logo_rights" value="1" form="logo-form" class="mt-0.5 size-4">
        <span>Wir dürfen dieses Logo verwenden (eigenes Logo oder mit Erlaubnis des Rechteinhabers).</span>
    </label>
    <x-field-error name="logo_rights" />
    <div><button type="submit" form="logo-form" class="btn btn-dark btn-sm">Logo hochladen</button></div>
    <p class="text-xs text-zinc-600">Am besten ein quadratisches oder querformatiges Logo mit transparentem oder weißem Hintergrund. Es wird auf höchstens {{ \App\Support\FanclubLogo::MAX_SIZE }} Pixel verkleinert.</p>
</div>
