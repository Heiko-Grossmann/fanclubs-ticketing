@php($user = auth()->user())
<x-layouts.app title="Zugang anfragen">
    <div class="card mx-auto max-w-xl">
        @if ($requested = session('fanclub_requested'))
            <h2 class="text-3xl">Danke, deine Anfrage ist eingegangen</h2>
            <p class="mt-3 text-zinc-700">
                Wir prüfen die Anfrage für <b>{{ $requested['name'] }}</b> und melden uns an
                <b>{{ $requested['email'] }}</b>, sobald der Fanclub freigeschaltet ist.
            </p>
            <a href="{{ url('/') }}" class="btn btn-dark mt-5">Zur Startseite</a>
        @else
            <h2 class="text-3xl">Zugang für deinen Fanclub anfragen</h2>
            <p class="mt-2 text-sm text-zinc-600">
                Wir prüfen die Anfrage und schalten den Fanclub frei. Die angegebene Kontaktperson wird erster Admin.
            </p>

            <form method="POST" action="{{ route('fanclub-request.store') }}" class="mt-5 grid gap-4">
                @csrf
                <label class="label">
                    Name des Fanclubs
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="150" class="input">
                </label>
                @error('name') <p class="error">{{ $message }}</p> @enderror

                <label class="label">
                    Wunschadresse (nur Kleinbuchstaben, Ziffern, Bindestriche)
                    <span class="flex items-center gap-1">
                        <span class="text-sm text-zinc-500">{{ url('/') }}/</span>
                        <input type="text" name="slug" value="{{ old('slug') }}" required pattern="[a-z0-9]+(-[a-z0-9]+)*" minlength="3" maxlength="40" class="input">
                    </span>
                </label>
                @error('slug') <p class="error">{{ $message }}</p> @enderror

                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="label">Vorname <input type="text" name="contact_first_name" value="{{ old('contact_first_name', $user?->first_name) }}" required maxlength="100" class="input"></label>
                    <label class="label">Nachname <input type="text" name="contact_last_name" value="{{ old('contact_last_name', $user?->last_name) }}" required maxlength="100" class="input"></label>
                </div>
                @error('contact_first_name') <p class="error">{{ $message }}</p> @enderror
                @error('contact_last_name') <p class="error">{{ $message }}</p> @enderror

                <label class="label">
                    E-Mail-Adresse
                    <input type="email" name="contact_email" value="{{ old('contact_email', $user?->email) }}" required class="input">
                </label>
                @error('contact_email') <p class="error">{{ $message }}</p> @enderror

                <label class="label">
                    Nachricht (optional)
                    <textarea name="request_message" rows="4" maxlength="2000" class="input">{{ old('request_message') }}</textarea>
                </label>
                @error('request_message') <p class="error">{{ $message }}</p> @enderror

                <button type="submit" class="btn btn-primary">Anfrage senden</button>
            </form>
        @endif
    </div>
</x-layouts.app>
