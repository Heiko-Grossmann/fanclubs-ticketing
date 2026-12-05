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
        @if (auth()->user()->canProvideSupport() && ! $supportPreview)
            <div class="card max-w-xl">
                <h2 class="text-3xl">Du bist als {{ auth()->user()->is_platform_admin ? 'Plattform-Admin' : 'Support' }} angemeldet</h2>
                <p class="mt-2 text-sm text-zinc-600">
                    Konten des Plattform-Teams sind nie Mitglied eines Fanclubs. Den Admin-Bereich von {{ $fanclub->name }} öffnest du
                    über eine Support-Sitzung (zeitlich begrenzt, für den Fanclub sichtbar protokolliert). Als Mitglied meldest du dich ab
                    und mit deiner privaten Adresse wieder an.
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('platform.support.index', ['fanclub' => $fanclub->id]) }}" class="btn btn-dark">Support-Sitzung starten</a>
                    @if (auth()->user()->is_platform_admin)
                        <a href="{{ route('platform.fanclubs.show', ['fanclub' => $fanclub->slug]) }}" class="btn">Fanclub in der Plattform-Verwaltung</a>
                    @endif
                </div>
            </div>
        @elseif ($membership === null)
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
                @if ($supportPreview)
                <div>
                    <h1 class="text-4xl">Mitgliederansicht</h1>
                    <p class="mt-1 text-sm text-zinc-600">Vorschau im Support: so sehen aktive Mitglieder ohne Vorabberechtigung die Fahrten. Buchen ist nicht möglich.</p>
                </div>
                <a href="{{ route('fanclub.admin.dashboard') }}" class="btn btn-dark">Admin-Bereich</a>
                @else
                <div>
                    <h1 class="text-4xl">Hallo {{ auth()->user()->first_name }}</h1>
                    <p class="mt-1 text-sm text-zinc-600">
                        {{ $membership->isActiveAdmin() ? 'Admin · ' : '' }}{{ $membership->isActiveTreasurer() ? 'Kassenwart · ' : '' }}{{ $membership->clubMemberLabel() }}
                        @unless ($membership->is_club_member)
                            – du kannst buchen, sobald die Restplätze für Nichtmitglieder freigegeben sind.
                        @endunless
                        @if ($membership->advance_access !== \App\Enums\AdvanceAccess::None)
                            · Vorabbuchung als {{ $membership->advance_access->label() }}
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($membership->isActiveTreasurer())
                        <a href="{{ route('fanclub.treasury.index') }}" class="btn {{ $membership->isActiveAdmin() ? '' : 'btn-dark' }}">Kasse</a>
                    @endif
                    @if ($membership->isActiveAdmin())
                        <a href="{{ route('fanclub.admin.dashboard') }}" class="btn btn-dark">Admin-Bereich</a>
                    @endif
                </div>
                @endif
            </div>

            <h2 class="mt-8 text-2xl">Kommende Fahrten</h2>
            @forelse ($trips as $trip)
                @php
                    $phase = $trip->phase()->shownTo($membership);
                    $minPrice = $trip->categories->min(fn ($c) => $c->totalPriceCents($trip));
                @endphp
                <a href="{{ route('fanclub.trips.show', ['trip' => $trip]) }}"
                   class="card mt-3 grid gap-2 hover:border-zinc-400 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                    <div>
                        <div class="text-sm text-zinc-600">{{ $trip->venue->tripLabel() }} · {{ $trip->match_date->isoFormat('dd, DD.MM.YYYY') }}{{ $trip->kickoffLabel() ? ', '.$trip->kickoffLabel().' Uhr' : '' }}</div>
                        <div class="font-display text-3xl font-bold">{{ $trip->opponent }}</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                        @if (in_array($trip->id, $orderedTripIds))
                            <span class="chip bg-brand text-white">Deine Bestellung</span>
                        @endif
                        <span @class(['chip', 'bg-accent text-on-accent' => $phase->acceptsBookings()])>{{ $phase->label() }}</span>
                        @if ($minPrice !== null)
                            <span class="text-sm text-zinc-600">ab {{ \App\Support\Money::format($minPrice) }} inkl. Bus</span>
                        @endif
                    </div>
                </a>
            @empty
                <div class="card mt-3">
                    <p class="text-sm text-zinc-600">Sobald der Fanclub Fahrten veröffentlicht, erscheinen sie hier.</p>
                </div>
            @endforelse
        @endif
    @endguest
</x-layouts.app>
