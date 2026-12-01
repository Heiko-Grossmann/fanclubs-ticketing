@php
    use App\Enums\OrderItemType;
    use App\Support\Money;
    /** @var \App\Models\Order $order */
    /** @var \App\Models\Trip $trip */
    $canGiveBack = $trip->isVisibleToMembers();
@endphp
<section id="bestellung" class="card mt-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl">Deine Bestellung</h2>
            <p class="text-sm text-zinc-600">{{ $order->number }} · eingereicht {{ $order->created_at->isoFormat('dd DD.MM. HH:mm') }} Uhr · schreibgeschützt</p>
        </div>
        <span class="chip">{{ $order->review_status->label() }}</span>
    </div>

    @error('item')
        <p class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    <div class="mt-4 divide-y divide-zinc-200">
        @foreach ($order->items as $item)
            <div class="grid gap-2 py-3 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1.6fr)_auto_auto] md:items-start" x-data="{ editing: false }">
                <div>
                    <b>{{ $item->fullName() }}</b>
                    @unless ($item->is_member)
                        <span class="text-sm text-zinc-600">(Nichtmitglied{{ $item->surcharge_cents > 0 ? ', inkl. '.\App\Support\Money::format($item->surcharge_cents).' Aufpreis' : '' }})</span>
                    @endunless
                    <div class="text-sm text-zinc-600">{{ $item->description() }}</div>
                </div>

                <div class="text-sm break-all">
                    @if ($item->type === OrderItemType::BusOnly)
                        <span class="text-zinc-600">Keine Ticket-E-Mail nötig</span>
                    @else
                        <div x-show="!editing">
                            {{ $item->email }}
                            @if ($item->email_changed_at) <span class="text-xs font-semibold text-amber-800">geändert</span> @endif
                            @if ($item->status->allowsEmailChange())
                                <button type="button" class="ml-1 cursor-pointer text-sm underline" @click="editing = true">ändern</button>
                            @endif
                        </div>
                        @if ($item->status->allowsEmailChange())
                            <form x-show="editing" x-cloak method="POST" action="{{ route('fanclub.trips.items.email', ['trip' => $trip, 'item' => $item]) }}" class="flex flex-wrap gap-2">
                                @csrf @method('PATCH')
                                <input type="email" name="email" value="{{ $item->email }}" class="input min-h-9 max-w-64 py-1 text-sm" required aria-label="Neue E-Mail für das Ticket von {{ $item->fullName() }}">
                                <button type="submit" class="btn btn-dark btn-sm">Speichern</button>
                                <button type="button" class="btn btn-sm" @click="editing = false">Abbrechen</button>
                            </form>
                        @endif
                    @endif
                </div>

                <div class="flex items-center gap-3 md:block md:text-right">
                    <b class="tabular-nums">{{ Money::format($item->price_cents) }}</b>
                    <span class="chip {{ $item->status->chipClass() }} md:mt-1">{{ $item->status->label() }}</span>
                </div>

                <div class="md:text-right">
                    @if ($canGiveBack && $item->status->canBeWithdrawn())
                        <form method="POST" action="{{ route('fanclub.trips.items.give-back', ['trip' => $trip, 'item' => $item]) }}"
                              data-confirm="Anfrage für {{ $item->fullName() }} zurückziehen?" onsubmit="return confirm(this.dataset.confirm)">
                            @csrf
                            <button type="submit" class="btn btn-sm">Zurückziehen</button>
                        </form>
                    @elseif ($canGiveBack && $item->status->canRequestReturn())
                        <form method="POST" action="{{ route('fanclub.trips.items.give-back', ['trip' => $trip, 'item' => $item]) }}"
                              data-confirm="Ticket von {{ $item->fullName() }} wieder abgeben? Der Vorstand bestätigt die Abgabe und regelt eine Erstattung direkt mit dir."
                              onsubmit="return confirm(this.dataset.confirm)">
                            @csrf
                            <button type="submit" class="btn btn-sm">Wieder abgeben</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-3 flex justify-between gap-3 rounded-xl bg-chalk px-4 py-3">
        <span>Summe offener und gebuchter Positionen</span>
        <b class="tabular-nums">{{ Money::format($order->openTotalCents()) }}</b>
    </div>

    @php
        $openRequests = $order->paymentRequests->whereNull('paid_at');
        $bank = $fanclub?->bankAccount();
    @endphp
    @foreach ($openRequests as $pr)
        <div class="mt-4 grid gap-4 rounded-xl border-2 border-accent p-4 sm:grid-cols-[minmax(0,1fr)_auto]">
            <div class="text-sm">
                <h3 class="text-xl">Bitte überweisen bis {{ $pr->due_on->isoFormat('dd, DD.MM.YYYY') }}</h3>
                @if ($bank)
                    <dl class="mt-2 grid grid-cols-[8.5rem_minmax(0,1fr)] gap-x-3 gap-y-1">
                        <dt class="text-zinc-600">Empfänger</dt><dd><b>{{ $bank['holder'] }}</b></dd>
                        <dt class="text-zinc-600">IBAN</dt><dd class="font-mono break-all"><b>{{ \App\Support\Iban::format($bank['iban']) }}</b></dd>
                        @if ($bank['bic']) <dt class="text-zinc-600">BIC</dt><dd class="font-mono">{{ $bank['bic'] }}</dd> @endif
                        <dt class="text-zinc-600">Betrag</dt><dd><b class="tabular-nums">{{ Money::format($pr->amount_cents) }}</b></dd>
                        <dt class="text-zinc-600">Verwendungszweck</dt><dd class="font-mono"><b>{{ $pr->reference }}</b></dd>
                    </dl>
                    <p class="mt-2 text-zinc-600">Das Geld geht direkt an den Fanclub. Bitte als Verwendungszweck nur die Nummer angeben.</p>
                @else
                    <p class="mt-2">Betrag {{ Money::format($pr->amount_cents) }}, Verwendungszweck <b>{{ $pr->reference }}</b>. Die Bankverbindung steht in der Zahlungsaufforderung per E-Mail.</p>
                @endif
            </div>
            @if ($bank)
                <figure class="justify-self-center text-center text-xs text-zinc-600">
                    <div class="size-44 [&>svg]:size-full">{!! (new \App\Support\GiroCode($bank['holder'], $bank['iban'], $bank['bic'], $pr->amount_cents, $pr->reference))->svg(176) !!}</div>
                    <figcaption>GiroCode für die Banking-App</figcaption>
                </figure>
            @endif
        </div>
    @endforeach

    @if ($order->contact_email || $order->contact_phone)
        <p class="mt-3 text-sm text-zinc-600">Kontakt für Rückfragen: {{ collect([$order->contact_email, $order->contact_phone])->filter()->implode(' · ') }}</p>
    @endif

    <p class="mt-3 text-sm text-zinc-600">
        Änderungen sind nur noch so möglich: Tickets nachbuchen, E-Mail-Adressen ändern (bis zur Zuweisung des Tickets)
        oder einzelne Tickets wieder abgeben. Eine Abgabe bestätigt der Vorstand; eine Erstattung regelt er direkt mit dir.
        @if ($openRequests->isEmpty()) Bitte überweise erst nach der Zahlungsaufforderung. @endif
    </p>
</section>
