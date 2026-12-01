{{--
    Small "i" icon with a help text. Opens on hover, focus and tap (touch has no hover);
    closes on mouse leave, Escape, tap outside or a second tap.
    Usage: <x-info-tip>Text</x-info-tip>
--}}
@props(['label' => 'Info'])
<span x-data="{ open: false, pinned: false }"
      @mouseenter="open = true" @mouseleave="if (!pinned) open = false"
      @keydown.escape.window="open = false; pinned = false"
      @click.outside="open = false; pinned = false"
      {{ $attributes->merge(['class' => 'relative inline-flex align-middle']) }}>
    <button type="button"
            class="inline-flex size-[18px] cursor-help items-center justify-center rounded-full border-[1.5px] border-zinc-500 font-sans text-[11px] leading-none font-semibold text-zinc-600 hover:border-zinc-800 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink"
            :aria-expanded="open.toString()" aria-label="{{ $label }}"
            @click.prevent="pinned = !pinned; open = pinned"
            @focus="open = true" @blur="if (!pinned) open = false">i</button>
    <span x-show="open" x-cloak x-transition.opacity role="tooltip"
          class="absolute bottom-[calc(100%+8px)] left-1/2 z-20 w-64 max-w-[80vw] -translate-x-1/2 rounded-lg bg-zinc-800 px-3 py-2 text-left text-sm leading-snug font-normal text-white">
        {{ $slot }}
    </span>
</span>
