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
    @livewireStyles
    <style>
        :root {
            --brand-primary: {{ $fanclub?->primaryColor() ?? \App\Models\Fanclub::DEFAULT_PRIMARY_COLOR }};
            --brand-accent: {{ $fanclub?->accentColor() ?? \App\Models\Fanclub::DEFAULT_ACCENT_COLOR }};
        }
    </style>
</head>
<body class="flex min-h-screen flex-col bg-white font-sans text-[15px] text-zinc-900 antialiased">
    <header class="bg-brand text-white">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3">
            <a href="{{ $fanclub ? route('fanclub.home') : route('home') }}" class="leading-tight">
                <span class="block font-display text-2xl font-bold">{{ $siteName }}</span>
                @if ($fanclub)
                    <span class="text-xs opacity-80">{{ config('app.name') }}</span>
                @endif
            </a>
            @auth
                <div class="flex items-center gap-3 text-sm">
                    <span class="hidden opacity-80 sm:inline">{{ auth()->user()->full_name }}</span>
                    <form method="POST" action="{{ $fanclub ? route('fanclub.logout') : route('platform.logout') }}">
                        @csrf
                        <button type="submit" class="cursor-pointer rounded-md bg-white/15 px-3 py-1.5 font-medium hover:bg-white/25">Abmelden</button>
                    </form>
                </div>
            @endauth
        </div>
    </header>

    <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-6">
        @if (session('status'))
            <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">
                {{ session('status') }}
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

    {{-- Livewire ships Alpine.js (used for small interactive parts like the countdown). --}}
    @livewireScripts
</body>
</html>
