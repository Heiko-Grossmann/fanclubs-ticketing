@props(['fanclub' => null, 'supportSession' => null])
@php
    /** @var \App\Models\User $user */
    $user = auth()->user();
    $roles = \App\Support\AccountRoles::forArea($user, $fanclub);
    if ($supportSession === null && $fanclub !== null && $user->canProvideSupport()) {
        $supportSession = app(\App\Support\SupportAccess::class)->resolve($user, $fanclub, request()->session());
    }
@endphp
{{-- Account menu in the header: who is signed in, with which e-mail and role(s) in this area. --}}
<div class="relative shrink-0 text-sm" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
            class="flex cursor-pointer items-center gap-2 rounded-md bg-white/15 px-3 py-1.5 font-medium hover:bg-white/25">
        <svg class="size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path d="M10 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0H3Z"/>
        </svg>
        <span class="hidden max-w-48 truncate sm:inline">{{ $user->full_name }}</span>
        <span class="sr-only sm:hidden">Konto</span>
        <svg class="size-3 shrink-0 opacity-80" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path d="M5.5 7.5 10 12l4.5-4.5h-9Z"/>
        </svg>
    </button>

    <div x-show="open" x-cloak x-transition.opacity.duration.100ms
         class="absolute right-0 z-40 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-lg border border-zinc-200 bg-white p-4 text-zinc-900 shadow-lg">
        <p class="font-semibold">{{ $user->full_name }}</p>
        <p class="break-all text-zinc-600">{{ $user->email }}</p>

        @if ($roles !== [])
            <p class="mt-3 text-xs uppercase tracking-wide text-zinc-500">{{ $fanclub && ! $user->canProvideSupport() ? $fanclub->name : 'Plattform' }}</p>
            <p>{{ implode(' · ', $roles) }}</p>
        @endif
        @if ($supportSession)
            <p class="mt-2 rounded-md border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-950">
                Support-Sitzung in {{ $supportSession->fanclub->name }} bis {{ $supportSession->expires_at->format('H:i') }} Uhr
            </p>
        @endif

        <div class="mt-4 flex items-center justify-between gap-3 border-t border-zinc-200 pt-3">
            <a href="{{ $fanclub ? route('fanclub.account') : route('account') }}" class="underline">Mein Konto</a>
            <form method="POST" action="{{ $fanclub ? route('fanclub.logout') : route('platform.logout') }}">
                @csrf
                <button type="submit" class="btn btn-sm">Abmelden</button>
            </form>
        </div>
    </div>
</div>
