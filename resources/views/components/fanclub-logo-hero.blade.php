@php
    /** @var \App\Models\Fanclub|null $fanclub */
    $fanclub = $fanclub ?? null;
    $logoUrl = $fanclub ? \App\Support\FanclubLogo::url($fanclub) : null;
@endphp
{{-- Larger logo on the login and registration pages: shows members they are at the right fanclub. --}}
@if ($logoUrl)
    <img src="{{ $logoUrl }}" alt="Logo {{ $fanclub->name }}" class="mx-auto mb-4 h-20 w-auto max-w-48 object-contain">
@endif
