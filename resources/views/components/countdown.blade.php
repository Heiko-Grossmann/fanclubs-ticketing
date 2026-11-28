{{--
    Live countdown to a point in time. Server time is the reference (clock skew of the
    device is compensated); the server checks booking times again on submit.
--}}
@props(['to'])
@php /** @var \Carbon\CarbonInterface $to */ @endphp
<span {{ $attributes }}
      x-data="{
          target: {{ $to->getTimestampMs() }},
          skew: {{ now()->getTimestampMs() }} - Date.now(),
          text: '',
          done: false,
          tick() {
              const ms = Math.max(0, this.target - (Date.now() + this.skew));
              this.done = ms === 0;
              const s = Math.floor(ms / 1000), d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
              this.text = d > 0 ? `${d} T ${h} Std ${m} Min` : `${h} Std ${m} Min ${s % 60} Sek`;
          },
      }"
      x-init="tick(); setInterval(() => tick(), 1000)">
    <span x-show="!done" x-text="text">{{ $to->diffForHumans(['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</span>
    <a x-show="done" x-cloak href="{{ request()->url() }}" class="underline">Jetzt geöffnet – Seite neu laden</a>
</span>
