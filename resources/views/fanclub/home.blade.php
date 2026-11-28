@php
    use App\Enums\MembershipStatus;
    /** @var \App\Models\Membership|null $membership */
@endphp
<x-layouts.app>
    @guest
        <section class="max-w-2xl">
            <h1 class="text-4xl">Auswärtsfahrten mit {{ $fanclub->name }}</h1>
            <p class="mt-3 text-zinc-600">
                Hier buchst du Tickets inklusive Busplatz für die Fahrten des Fanclubs.
                Melde dich mit deiner E-Mail-Adresse an. Bist du neu, registrierst du dich im selben Schritt;
                ein Admin des Fanclubs schaltet dich danach frei.
            </p>
            <a href="{{ route('fanclub.login') }}" class="btn btn-primary mt-6">Anmelden oder registrieren</a>
        </section>
    @else
        @if ($membership === null)
            <div class="card max-w-xl">
                <h2 class="text-3xl">Noch kein Zugang zu {{ $fanclub->name }}</h2>
                <p class="mt-2 text-sm text-zinc-600">Du bist angemeldet, aber noch nicht Mitglied in diesem Fanclub. Möchtest du Zugang anfragen?</p>
                <form method="POST" action="{{ route('fanclub.membership.request') }}" class="mt-4">
                    @csrf
                    <button type="submit" class="btn btn-primary">Zugang anfragen</button>
                </form>
            </div>
        @elseif ($membership->status === MembershipStatus::Pending)
            <div class="card max-w-xl">
                <h2 class="text-3xl">Danke, {{ auth()->user()->first_name }}!</h2>
                <p class="mt-2 text-zinc-600">
                    Deine Registrierung wartet auf Freigabe durch einen Admin von {{ $fanclub->name }}.
                    Du bekommst eine E-Mail, sobald du freigeschaltet bist.
                </p>
            </div>
        @elseif ($membership->status !== MembershipStatus::Active)
            <div class="card max-w-xl">
                <h2 class="text-3xl">Kein Zugang</h2>
                <p class="mt-2 text-zinc-600">Dein Zugang zu {{ $fanclub->name }} ist nicht aktiv. Wende dich bei Fragen an den Vorstand des Fanclubs.</p>
            </div>
        @else
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-4xl">Hallo {{ auth()->user()->first_name }}</h1>
                    <p class="mt-1 text-sm text-zinc-600">
                        {{ $membership->role->label() }}
                        @if ($membership->advance_access !== \App\Enums\AdvanceAccess::None)
                            · Vorabbuchung als {{ $membership->advance_access->label() }}
                        @endif
                    </p>
                </div>
                @if ($membership->isActiveAdmin())
                    <a href="{{ route('fanclub.admin.dashboard') }}" class="btn btn-dark">Admin-Bereich</a>
                @endif
            </div>

            <div class="card mt-6">
                <h2 class="text-2xl">Kommende Fahrten</h2>
                <p class="mt-2 text-sm text-zinc-600">Sobald der Fanclub Fahrten veröffentlicht, erscheinen sie hier.</p>
            </div>
        @endif
    @endguest
</x-layouts.app>
