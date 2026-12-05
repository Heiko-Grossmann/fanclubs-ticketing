@props(['fanclub' => null, 'supportSession' => null])
@php
    /** @var \App\Models\User $user */
    $user = auth()->user();
    $roles = \App\Support\AccountRoles::forArea($user, $fanclub);
    $membership = $user->canProvideSupport() ? null : \App\Support\AccountRoles::membershipIn($user, $fanclub);
    if ($supportSession === null && $fanclub !== null && $user->canProvideSupport()) {
        $supportSession = app(\App\Support\SupportAccess::class)->resolve($user, $fanclub, request()->session());
    }
    $links = array_filter([
        'Über mich' => $fanclub ? route('fanclub.account') : route('account'),
        'Admin-Bereich' => $fanclub && ($membership?->isActiveAdmin() || $supportSession) ? route('fanclub.admin.dashboard') : null,
        'Kasse' => $fanclub && $membership?->isActiveTreasurer() ? route('fanclub.treasury.index') : null,
        'Plattform' => ! $fanclub && $user->is_platform_admin ? route('platform.index') : null,
        'Support-Sitzungen' => ! $fanclub && $user->canProvideSupport() ? route('platform.support.index') : null,
        'Hilfe' => $fanclub ? route('fanclub.help') : route('help'),
        'Support' => \App\Http\Controllers\SupportRequestController::enabled()
            ? ($fanclub ? route('fanclub.support-request.create') : route('support-request.create'))
            : null,
    ]);
@endphp
{{-- Header menu: who is signed in (e-mail, roles in this area) and the personal pages. --}}
<div class="relative shrink-0 text-sm" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
            class="flex cursor-pointer items-center gap-2 rounded-md bg-white/15 px-3 py-1.5 font-medium hover:bg-white/25">
        <svg class="size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path d="M3 5h14v2H3V5Zm0 4h14v2H3V9Zm0 4h14v2H3v-2Z"/>
        </svg>
        Menü
    </button>

    <div x-show="open" x-cloak x-transition.opacity.duration.100ms
         class="absolute right-0 z-40 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-lg border border-zinc-200 bg-white py-2 text-zinc-900 shadow-lg">
        <div class="px-4 pt-1 pb-3">
            <p class="font-semibold">{{ $user->full_name }}</p>
            <p class="break-all text-zinc-600">{{ $user->email }}</p>
            @if ($roles !== [])
                <p class="mt-2 text-xs uppercase tracking-wide text-zinc-500">{{ $fanclub && ! $user->canProvideSupport() ? $fanclub->name : 'Plattform' }}</p>
                <p>{{ implode(' · ', $roles) }}</p>
            @endif
            @if ($supportSession)
                <p class="mt-2 rounded-md border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-950">
                    Support-Sitzung in {{ $supportSession->fanclub->name }} bis {{ $supportSession->expires_at->format('H:i') }} Uhr
                </p>
            @endif
        </div>

        <nav class="border-t border-zinc-200 py-1" aria-label="Menü">
            @foreach ($links as $label => $url)
                <a href="{{ $url }}" class="block px-4 py-2 hover:bg-zinc-100">{{ $label }}</a>
            @endforeach
        </nav>

        <form method="POST" action="{{ $fanclub ? route('fanclub.logout') : route('platform.logout') }}" class="border-t border-zinc-200 pt-1">
            @csrf
            <button type="submit" class="block w-full cursor-pointer px-4 py-2 text-left hover:bg-zinc-100">Abmelden</button>
        </form>
    </div>
</div>
