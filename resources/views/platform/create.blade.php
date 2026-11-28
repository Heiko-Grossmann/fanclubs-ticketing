<x-layouts.app title="Fanclub anlegen">
    <div class="card mx-auto max-w-xl">
        <h2 class="text-3xl">Fanclub anlegen</h2>
        <p class="mt-2 text-sm text-zinc-600">Der Fanclub ist sofort aktiv. Der erste Admin bekommt eine E-Mail mit den Zugangsadressen.</p>

        <form method="POST" action="{{ route('platform.fanclubs.store') }}" class="mt-5 grid gap-4">
            @csrf
            <label class="label">
                Name des Fanclubs
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="150" class="input">
            </label>
            @error('name') <p class="error">{{ $message }}</p> @enderror

            <label class="label">
                Adresse (nur Kleinbuchstaben, Ziffern, Bindestriche)
                <span class="flex items-center gap-1">
                    <span class="text-sm text-zinc-500">{{ url('/') }}/</span>
                    <input type="text" name="slug" value="{{ old('slug') }}" required pattern="[a-z0-9]+(-[a-z0-9]+)*" minlength="3" maxlength="40" class="input">
                </span>
            </label>
            @error('slug') <p class="error">{{ $message }}</p> @enderror

            <fieldset class="grid gap-4 rounded-xl border border-zinc-200 p-4">
                <legend class="px-1 text-sm font-semibold">Erster Admin</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="label">Vorname <input type="text" name="admin_first_name" value="{{ old('admin_first_name') }}" required maxlength="100" class="input"></label>
                    <label class="label">Nachname <input type="text" name="admin_last_name" value="{{ old('admin_last_name') }}" required maxlength="100" class="input"></label>
                </div>
                <label class="label">E-Mail-Adresse <input type="email" name="admin_email" value="{{ old('admin_email') }}" required class="input"></label>
                @error('admin_first_name') <p class="error">{{ $message }}</p> @enderror
                @error('admin_last_name') <p class="error">{{ $message }}</p> @enderror
                @error('admin_email') <p class="error">{{ $message }}</p> @enderror
            </fieldset>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn btn-primary">Anlegen</button>
                <a href="{{ route('platform.index') }}" class="btn">Abbrechen</a>
            </div>
        </form>
    </div>
</x-layouts.app>
