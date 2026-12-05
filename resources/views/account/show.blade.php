<x-layouts.app title="Mein Konto">
    <h1 class="text-4xl">Mein Konto</h1>

    <div class="mt-6 grid gap-6">
        <section class="card">
            <h2 class="text-2xl">Anmeldung</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]">
                <dt class="text-zinc-500">Name</dt>
                <dd>{{ $user->full_name }}</dd>
                <dt class="text-zinc-500">E-Mail-Adresse</dt>
                <dd class="break-all">{{ $user->email }}</dd>
                <dt class="text-zinc-500">Zwei-Faktor-Anmeldung</dt>
                <dd>
                    @if ($user->hasTwoFactorEnabled())
                        eingerichtet{{ $user->two_factor_confirmed_at ? ' am '.$user->two_factor_confirmed_at->format('d.m.Y') : '' }}
                    @elseif ($user->requiresTwoFactor())
                        noch nicht eingerichtet – <a href="{{ route('two-factor.setup') }}" class="underline">jetzt einrichten</a>
                    @else
                        nicht nötig (nur für Admins und Kassenwarte)
                    @endif
                </dd>
            </dl>
            <p class="mt-3 text-xs text-zinc-500">
                Du meldest dich mit einem Code an, den wir an diese Adresse schicken.
            </p>
        </section>

        <section class="card">
            <h2 class="text-2xl">Zugänge und Rollen</h2>
            @if ($platformRoles !== [])
                <p class="mt-3 text-sm"><b>Plattform:</b> {{ implode(' · ', $platformRoles) }}</p>
                <p class="mt-1 text-xs text-zinc-500">Zugriff auf Fanclubs nur über eine Support-Sitzung.</p>
            @endif
            @if ($memberships->isNotEmpty())
                <ul class="mt-3 divide-y divide-zinc-200 text-sm">
                    @foreach ($memberships as $m)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                            @if ($m['reachable'])
                                <a href="{{ route('fanclub.home', ['fanclub' => $m['fanclub']->slug]) }}" class="font-semibold underline">{{ $m['fanclub']->name }}</a>
                            @else
                                <span class="font-semibold">{{ $m['fanclub']->name }} <span class="font-normal text-zinc-500">(derzeit nicht erreichbar)</span></span>
                            @endif
                            <span class="text-zinc-600">{{ implode(' · ', $m['roles']) }}</span>
                        </li>
                    @endforeach
                </ul>
            @elseif ($platformRoles === [])
                <p class="mt-3 text-sm text-zinc-600">Du hast noch keinen Zugang zu einem Fanclub.</p>
            @endif
        </section>

        <section class="card">
            <h2 class="text-2xl">Angemeldete Geräte</h2>
            <p class="mt-1 text-sm text-zinc-600">
                Geräte mit Aktivität in den letzten {{ config('session.lifetime') }} Minuten.
                Mit „Gerät merken“ bleibt ein Gerät bis zu 30 Tage angemeldet, auch wenn es hier nicht mehr auftaucht.
            </p>
            @if ($devices->isNotEmpty())
                <ul class="mt-3 divide-y divide-zinc-200 text-sm">
                    @foreach ($devices as $d)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 py-2">
                            <span>{{ $d['device'] }} @if ($d['current'])<span class="ml-1 rounded bg-green-100 px-1.5 py-0.5 text-xs font-semibold text-green-900">dieses Gerät</span>@endif</span>
                            <span class="text-zinc-500">zuletzt aktiv {{ $d['last_active']->format('d.m.Y, H:i') }} Uhr</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ $fanclub ? route('fanclub.account.logout-others') : route('account.logout-others') }}" class="mt-4"
                  data-confirm="Auf allen anderen Geräten abmelden? Auch gemerkte Geräte brauchen dann einen neuen Code."
                  data-confirm-ok="Abmelden">
                @csrf
                <button type="submit" class="btn">Auf allen anderen Geräten abmelden</button>
            </form>
        </section>
    </div>
</x-layouts.app>
