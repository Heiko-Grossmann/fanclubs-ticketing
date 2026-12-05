@php use App\Enums\FanclubStatus; @endphp
<x-layouts.app title="Plattformverwaltung">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl">Fanclubs</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('platform.support.index') }}" class="btn">Support</a>
            <a href="{{ route('platform.fanclubs.create') }}" class="btn btn-primary">+ Fanclub anlegen</a>
        </div>
    </div>

    @error('admins')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    <div class="mt-6 grid gap-4">
        @forelse ($fanclubs as $club)
            <div class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        @if ($club->status === FanclubStatus::Requested)
                            <b class="text-lg">{{ $club->name }}</b>
                        @else
                            <a href="{{ route('platform.fanclubs.show', ['fanclub' => $club]) }}" class="text-lg font-bold underline-offset-2 hover:underline">{{ $club->name }}</a>
                        @endif
                        <span class="chip {{ $club->status === FanclubStatus::Requested ? 'bg-amber-50 text-amber-900' : ($club->status === FanclubStatus::Suspended ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800') }}">
                            {{ $club->status->label() }}
                        </span>
                        <div class="text-sm text-zinc-600">
                            <span class="font-mono">/{{ $club->slug }}</span> · {{ $club->memberships_count }} Mitgliedschaften
                            @if ($club->tariffLabel()) · Tarif {{ $club->tariffLabel() }} @endif
                            @if ($club->contract_ends_at) · Vertrag bis {{ $club->contract_ends_at->isoFormat('DD.MM.YYYY') }} @endif
                        </div>
                        @if ($club->status === FanclubStatus::Requested)
                            <div class="mt-2 text-sm">
                                Kontakt: {{ $club->contact_first_name }} {{ $club->contact_last_name }}, {{ $club->contact_email }}
                                <span class="text-zinc-500">· angefragt {{ $club->created_at->format('d.m.Y H:i') }}
                                    · wird ohne Bearbeitung am {{ $club->requestExpiresAt()->format('d.m.Y') }} gelöscht</span>
                            </div>
                            @if ($club->request_message)
                                <p class="mt-1 text-sm whitespace-pre-line text-zinc-600">{{ $club->request_message }}</p>
                            @endif
                        @endif
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @if ($club->status === FanclubStatus::Requested)
                            <form method="POST" action="{{ route('platform.fanclubs.approve', ['fanclub' => $club]) }}">
                                @csrf
                                <button type="submit" class="btn btn-dark btn-sm">Freischalten</button>
                            </form>
                            <div x-data="{ open: false }">
                                <button type="button" class="btn btn-sm" x-show="!open" @click="open = true">Ablehnen …</button>
                                <form method="POST" action="{{ route('platform.fanclubs.destroy', ['fanclub' => $club]) }}"
                                      x-show="open" x-cloak class="grid w-72 max-w-full gap-2"
                                      data-confirm="Anfrage „{{ $club->name }}“ wirklich ablehnen? Die Anfrage wird gelöscht und {{ $club->contact_email }} bekommt eine Absage per E-Mail." data-confirm-ok="Ablehnen" data-confirm-danger>
                                    @csrf @method('DELETE')
                                    <label class="label">
                                        Absagegrund (optional, steht in der E-Mail)
                                        <textarea name="reason" rows="3" maxlength="2000" class="input"></textarea>
                                    </label>
                                    <div class="flex gap-2">
                                        <button type="submit" class="btn btn-sm border-red-300 text-red-800">Ablehnen und Absage senden</button>
                                        <button type="button" class="btn btn-sm" @click="open = false">Abbrechen</button>
                                    </div>
                                </form>
                            </div>
                        @else
                            @if ($club->isActive())
                                <a href="{{ route('fanclub.home', ['fanclub' => $club->slug]) }}" class="btn btn-sm">Öffnen</a>
                                <a href="{{ route('platform.support.index', ['fanclub' => $club->id]) }}" class="btn btn-sm">Support</a>
                            @endif
                            <form method="POST" action="{{ route('platform.fanclubs.status', ['fanclub' => $club]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ $club->isActive() ? FanclubStatus::Suspended->value : FanclubStatus::Active->value }}">
                                <button type="submit" class="btn btn-sm">{{ $club->isActive() ? 'Sperren' : 'Entsperren' }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <p class="text-zinc-600">Noch keine Fanclubs.</p>
        @endforelse
    </div>
</x-layouts.app>
