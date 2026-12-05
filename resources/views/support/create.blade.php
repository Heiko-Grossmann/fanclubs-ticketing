<x-layouts.app title="Support">
    <div class="card mx-auto max-w-xl">
        <h1 class="text-3xl">Support</h1>
        <p class="mt-2 text-sm text-zinc-600">
            Du hast eine Frage oder ein Problem mit {{ config('app.name') }}? Schreib uns kurz, worum es geht.
            Wir antworten an <b>{{ auth()->user()->email }}</b>.
            @if ($fanclub)
                Fragen zu Fahrten, Tickets, Zahlungen oder deiner Freischaltung beantwortet am schnellsten der Vorstand von {{ $fanclub->name }}.
            @endif
        </p>
        <p class="mt-2 text-sm">
            Vielleicht hilft auch schon die <a href="{{ $fanclub ? route('fanclub.help') : route('help') }}" class="underline">Hilfe</a>.
        </p>

        <form method="POST" action="{{ $fanclub ? route('fanclub.support-request.store') : route('support-request.store') }}" class="mt-5 grid gap-4" novalidate>
            @csrf
            <label class="label">
                Betreff
                <input type="text" name="subject" value="{{ old('subject') }}" required maxlength="150" class="input">
                <x-field-error name="subject" />
            </label>
            <label class="label">
                Nachricht
                <textarea name="message" rows="7" required maxlength="5000" class="input">{{ old('message') }}</textarea>
                <x-field-error name="message" />
            </label>
            <p class="text-xs text-zinc-500">
                Mit der Anfrage schicken wir deinen Namen, deine E-Mail-Adresse{{ $fanclub ? ', den Fanclub' : '' }} und deine Rolle mit.
                Die Anfrage wird per E-Mail zugestellt und nicht in der Plattform gespeichert.
            </p>
            <div>
                <button type="submit" class="btn btn-primary">Anfrage senden</button>
            </div>
        </form>
    </div>
</x-layouts.app>
