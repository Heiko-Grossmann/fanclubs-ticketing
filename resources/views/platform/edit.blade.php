<x-layouts.app :title="$club->name.' bearbeiten'">
    <div class="card mx-auto max-w-xl">
        <h2 class="text-3xl">Fanclub bearbeiten</h2>

        <form method="POST" action="{{ route('platform.fanclubs.update', ['fanclub' => $club]) }}" class="mt-5 grid gap-4" novalidate
              x-data="{ slug: @js(old('slug', $club->slug)), original: @js($club->slug) }">
            @csrf @method('PUT')
            <label class="label">
                Name des Fanclubs
                <input type="text" name="name" value="{{ old('name', $club->name) }}" required maxlength="150" class="input">
                <x-field-error name="name" />
            </label>

            <label class="label">
                Adresse (nur Kleinbuchstaben, Ziffern, Bindestriche)
                <span class="flex items-center gap-1">
                    <span class="text-sm text-zinc-500">{{ url('/') }}/</span>
                    <input type="text" name="slug" x-model="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" minlength="3" maxlength="40" class="input">
                </span>
                <x-field-error name="slug" />
            </label>
            <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900" x-show="slug !== original" x-cloak>
                Neue Adresse: Links und Lesezeichen auf /<span x-text="original"></span> werden weitergeleitet.
                Teile die neue Adresse trotzdem dem Fanclub mit (z. B. für die Vereinsseite).
            </p>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="label">
                    Tarif
                    <input type="text" name="plan" value="{{ old('plan', $club->plan) }}" maxlength="50" class="input" list="plans">
                    <datalist id="plans">
                        @foreach ($plans as $plan) <option value="{{ $plan }}"> @endforeach
                    </datalist>
                    <x-field-error name="plan" />
                </label>
                <label class="label">
                    Vertragsende (leer = unbefristet)
                    <input type="date" name="contract_ends_at" value="{{ old('contract_ends_at', $club->contract_ends_at?->toDateString()) }}" class="input">
                    <x-field-error name="contract_ends_at" />
                </label>
            </div>

            <x-color-scheme-picker :selected="$club->colorSchemeKey()" />

            <div class="border-t border-zinc-200 pt-4">
                <x-logo-upload :fanclub="$club" />
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a href="{{ route('platform.fanclubs.show', ['fanclub' => $club]) }}" class="btn">Abbrechen</a>
            </div>
        </form>
        <x-logo-upload-forms :store-url="route('platform.fanclubs.logo.store', ['fanclub' => $club])" :destroy-url="route('platform.fanclubs.logo.destroy', ['fanclub' => $club])" />
    </div>
</x-layouts.app>
