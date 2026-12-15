@props(['title' => null])
@php
    /** @var \App\Models\Fanclub|null $fanclub */
    $fanclub = $fanclub ?? null;
    $siteName = $fanclub?->name ?? config('app.name');
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ? $title.' · ' : '' }}{{ $siteName }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root { {{ \App\Support\ColorSchemes::cssVariables($fanclub?->colorSchemeKey()) }} }
    </style>
</head>
<body class="flex min-h-screen flex-col bg-white font-sans text-[15px] text-zinc-900 antialiased">
    <header class="bg-brand text-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ $fanclub ? route('fanclub.home') : route('home') }}" class="flex min-w-0 items-center gap-3 leading-tight">
                @if ($logoUrl = $fanclub ? \App\Support\FanclubLogo::url($fanclub) : null)
                    <img src="{{ $logoUrl }}" alt="" class="h-8 w-auto max-w-20 shrink-0 rounded-md bg-white object-contain p-0.5 sm:h-10 sm:max-w-28">
                @endif
                <span class="min-w-0">
                    <span class="block font-display text-2xl font-bold">{{ $siteName }}</span>
                    @if ($fanclub)
                        <span class="text-xs opacity-80">{{ config('app.name') }}</span>
                    @endif
                </span>
            </a>
            @auth
                <x-account-menu :fanclub="$fanclub" :support-session="$supportSession ?? null" />
            @else
                <a href="{{ $fanclub ? route('fanclub.help') : route('help') }}" class="shrink-0 rounded-md bg-white/15 px-3 py-1.5 text-sm font-medium hover:bg-white/25">Hilfe</a>
            @endauth
        </div>
    </header>

    @if ($supportSession ?? null)
        <div class="border-b border-amber-300 bg-amber-50 text-sm text-amber-950" role="status">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2 px-4 py-2">
                <span>
                    <b>Support-Sitzung</b> · Anlass: {{ $supportSession->reason }} · endet um {{ $supportSession->expires_at->format('H:i') }} Uhr ·
                    Aktionen werden als Support protokolliert
                </span>
                <span class="flex flex-wrap items-center gap-3">
                @if ($supportPreview ?? false)
                    <a href="{{ route('fanclub.admin.dashboard', ['fanclub' => $supportSession->fanclub->slug]) }}" class="underline">Admin-Bereich</a>
                @else
                    <a href="{{ route('fanclub.home', ['fanclub' => $supportSession->fanclub->slug]) }}" class="underline">Mitgliederansicht</a>
                @endif
                <form method="POST" action="{{ route('platform.support.end') }}">
                    @csrf
                    <button type="submit" class="cursor-pointer rounded-md border border-amber-400 bg-white px-3 py-1 font-medium hover:bg-amber-100">Sitzung beenden</button>
                </form>
                </span>
            </div>
        </div>
    @endif

    <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-6">
        @if (session('status'))
            <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">
                {{ session('status') }}
            </div>
        @endif
        @if (session('warning'))
            <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" role="alert">
                {{ session('warning') }}
            </div>
        @endif

        {{ $slot }}
    </main>

    <footer class="border-t border-zinc-200 text-xs text-zinc-500">
        <div class="mx-auto flex max-w-5xl flex-wrap gap-x-3 gap-y-1 px-4 py-4">
            <span>{{ config('app.name') }} · Nur technisch notwendige Cookies</span>
            <a href="{{ route('imprint') }}" class="underline">Impressum</a>
            <a href="{{ $fanclub ? route('fanclub.privacy') : route('privacy') }}" class="underline">Datenschutz</a>
        </div>
    </footer>

    <x-confirm-dialog />
</body>
</html>
