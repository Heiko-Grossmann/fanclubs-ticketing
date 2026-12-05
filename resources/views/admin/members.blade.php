@php
    use App\Enums\AdvanceAccess;
    use App\Enums\MembershipRole;
    use App\Enums\MembershipStatus;
@endphp
<x-layouts.app title="Mitglieder">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl">Mitglieder</h1>
        <a href="{{ route('fanclub.admin.dashboard') }}" class="text-sm underline">Zurück zur Admin-Übersicht</a>
    </div>

    @error('membership')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    {{-- Open registrations --}}
    <section id="offen" class="card mt-6">
        <h2 class="text-2xl">Offene Registrierungen</h2>
        <p class="mt-1 text-sm text-zinc-600">
            Adressen auf der <a href="{{ route('fanclub.admin.member-list.index') }}" class="underline">Mitgliederliste</a> werden automatisch freigeschaltet.
            Nichtmitglieder buchen erst ab der Freigabe der Restplätze.
        </p>
        @forelse ($pending as $membership)
            @php $match = $pendingMatches[$membership->id] ?? null; @endphp
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 py-3 last:border-0">
                <div>
                    <b>{{ $membership->user->full_name }}</b>
                    @if ($match)
                        <span class="chip {{ $match['result']->chipClass() }}" title="Abgleich mit der Mitgliederliste">
                            {{ $match['result']->label() }}{{ $match['suggestion'] ? ': '.$match['suggestion'] : '' }}
                        </span>
                    @endif
                    <div class="text-sm text-zinc-600">{{ $membership->user->email }} · registriert {{ $membership->created_at->format('d.m.Y H:i') }}</div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('fanclub.admin.members.update', ['membership' => $membership]) }}" class="flex flex-wrap items-center gap-2">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="{{ MembershipStatus::Active->value }}">
                        <select name="is_club_member" class="input min-h-9 w-auto py-1 text-sm" aria-label="Mitglied des Fanclubs">
                            <option value="1" @selected($match && $match['result'] === \App\Enums\MemberMatch::Exact)>als Mitglied</option>
                            <option value="0" @selected(! $match || $match['result'] !== \App\Enums\MemberMatch::Exact)>als Nichtmitglied</option>
                        </select>
                        <button type="submit" class="btn btn-dark btn-sm">Freigeben</button>
                    </form>
                    <form method="POST" action="{{ route('fanclub.admin.members.update', ['membership' => $membership]) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="{{ MembershipStatus::Rejected->value }}">
                        <button type="submit" class="btn btn-sm">Ablehnen</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="mt-2 text-sm text-zinc-600">Keine offenen Registrierungen.</p>
        @endforelse
    </section>

    {{-- Members --}}
    <section class="card mt-6">
        <h2 class="text-2xl">Konten mit Zugang</h2>
        <p class="mt-1 text-sm text-zinc-600">
            Rollen: <b>Admin</b> verwaltet Fahrten, Bestellungen und Mitglieder. <b>Kassenwart</b> sieht die Zahlungsaufforderungen und vermerkt Zahlungseingänge.
            Zahlungseingänge vermerken kann nur, wer Kassenwart ist, auch Admins; du kannst dir die Rolle selbst geben.
        </p>

        <form method="GET" class="mt-3 flex flex-wrap items-end gap-3">
            <label class="label min-w-48 flex-1">
                Suche nach Name oder E-Mail
                <input type="search" name="q" value="{{ $search }}" class="input">
            </label>
            <label class="label">
                Status
                <select name="status" class="input">
                    <option value="">Alle</option>
                    @foreach ([MembershipStatus::Active, MembershipStatus::Blocked, MembershipStatus::Rejected] as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn">Filtern</button>
        </form>

        <div class="mt-4">
            @forelse ($members as $membership)
                @php $isSelf = $membership->user_id === auth()->id(); @endphp
                <div class="grid gap-3 border-b border-zinc-200 py-3 last:border-0 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
                    <div>
                        <b>{{ $membership->user->full_name }}</b>
                        @if ($isSelf) <span class="chip">Du</span> @endif
                        @unless ($membership->is_club_member) <span class="chip">Nichtmitglied</span> @endunless
                        @if ($membership->status !== MembershipStatus::Active)
                            <span class="chip bg-red-50 text-red-800">{{ $membership->status->label() }}</span>
                        @endif
                        <div class="text-sm break-all text-zinc-600">{{ $membership->user->email }}</div>
                    </div>

                    <form method="POST" action="{{ route('fanclub.admin.members.update', ['membership' => $membership]) }}" class="flex flex-wrap items-end gap-2">
                        @csrf @method('PATCH')
                        <fieldset class="label text-xs">
                            <legend>Rollen</legend>
                            <div class="flex min-h-9 flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                <label class="flex items-center gap-1.5" @if ($isSelf) title="Deine eigene Admin-Rolle kann nur ein anderer Admin ändern." @endif>
                                    @unless ($isSelf) <input type="hidden" name="is_admin" value="0"> @endunless
                                    <input type="checkbox" name="is_admin" value="1" class="size-4" @checked($membership->role === MembershipRole::Admin) @disabled($isSelf)>
                                    Admin
                                </label>
                                <label class="flex items-center gap-1.5" title="Vermerkt Zahlungseingänge. Admins haben das nicht automatisch.">
                                    <input type="hidden" name="is_treasurer" value="0">
                                    <input type="checkbox" name="is_treasurer" value="1" class="size-4" @checked($membership->is_treasurer)>
                                    Kassenwart
                                </label>
                            </div>
                        </fieldset>
                        <label class="label text-xs">
                            Mitglied
                            <select name="is_club_member" class="input min-h-9 py-1 text-sm">
                                <option value="1" @selected($membership->is_club_member)>Ja</option>
                                <option value="0" @selected(! $membership->is_club_member)>Nein</option>
                            </select>
                        </label>
                        <label class="label text-xs">
                            Vorabbuchung
                            <select name="advance_access" class="input min-h-9 py-1 text-sm">
                                @foreach (AdvanceAccess::cases() as $access)
                                    <option value="{{ $access->value }}" @selected($membership->advance_access === $access)>{{ $access->label() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="btn btn-sm">Speichern</button>
                    </form>

                    @unless ($isSelf)
                        <div class="md:col-span-2">
                            <form method="POST" action="{{ route('fanclub.admin.members.update', ['membership' => $membership]) }}">
                                @csrf @method('PATCH')
                                @if ($membership->status === MembershipStatus::Active)
                                    <input type="hidden" name="status" value="{{ MembershipStatus::Blocked->value }}">
                                    <button type="submit" class="cursor-pointer text-xs text-red-700 underline">Zugang sperren</button>
                                @else
                                    <input type="hidden" name="status" value="{{ MembershipStatus::Active->value }}">
                                    <button type="submit" class="cursor-pointer text-xs underline">Zugang wieder aktivieren</button>
                                @endif
                            </form>
                        </div>
                    @endunless
                </div>
            @empty
                <p class="mt-2 text-sm text-zinc-600">Keine Mitglieder gefunden.</p>
            @endforelse
        </div>

        <div class="mt-4">{{ $members->links() }}</div>
    </section>
</x-layouts.app>
