{{--
    Booking / follow-up booking form (Alpine). $booking comes from TripController::bookingOptions().
    The server re-checks every rule in PlaceOrder; this form only guides.
--}}
@php
    /** @var array<string, mixed> $booking */
    /** @var \App\Models\Trip $trip */
    /** @var \App\Models\Order|null $order */
    $isFollowUp = $order !== null;
    $title = $isFollowUp
        ? ($booking['isAdvance'] ? 'Weitere Vorab-Tickets buchen' : 'Tickets oder Busplätze nachbuchen')
        : ($booking['isAdvance'] ? 'Vorabbuchung ('.$membership->advance_access->label().')' : ($booking['isRequest'] ? 'Tickets anfragen' : 'Tickets bestellen'));
    $hasOldInput = old('tickets') !== null || old('bus') !== null || old('consent') !== null;
@endphp
<section id="buchen" class="card mt-6"
         x-data="{
             cfg: @js($booking),
             open: @js(! $isFollowUp || $hasOldInput || $errors->has('booking')),
             tickets: [],
             bus: [],
             key: 0,
             contactEmail: @js(old('contact_email', $booking['contactEmail'])),
             contactPhone: @js(old('contact_phone', $booking['contactPhone'])),
             closed: false,
             timer: null,
             // Free seats are only a hint; nothing is reserved until the booking is submitted.
             async refresh() {
                 if (document.hidden || this.closed) return;
                 try {
                     const res = await fetch(@js(route('fanclub.trips.availability', ['trip' => $trip])), { headers: { Accept: 'application/json' } });
                     if (!res.ok) return;
                     const data = await res.json();
                     if (!data.open) { this.closed = true; clearInterval(this.timer); return; }
                     data.categories.forEach(u => {
                         const c = this.cfg.categories.find(x => x.id === u.id);
                         if (c) { c.free = u.free; c.available = u.available; }
                     });
                     this.cfg.maxBus = data.maxBus;
                 } catch (e) { /* offline: keep the last numbers */ }
             },
             keepTogether: @js((string) old('keep_together', '1')),
             get together() { return this.cfg.canWaitlist && this.tickets.length > 1 && this.keepTogether === '1' },
             get shortages() {
                 const out = [];
                 for (const c of this.cfg.categories) {
                     const n = this.tickets.filter(r => Number(r.category_id) === c.id).length;
                     if (c.free === null || n <= c.free) continue;
                     const head = c.free === 0 ? `${c.name}: ausgebucht` : `${c.name}: nur noch ${c.free} frei`;
                     out.push(!this.cfg.canWaitlist
                         ? `${head}. Bitte passe deine Auswahl an.`
                         : this.together
                             ? `${head}. Weil du alle Tickets zusammen möchtest, kommen alle ${this.tickets.length} auf die Warteliste.`
                             : `${head}, ${n - c.free} ${n - c.free === 1 ? 'Ticket kommt' : 'Tickets kommen'} auf die Warteliste.`);
                 }
                 if (this.bus.length > this.cfg.maxBus) {
                     out.push(this.cfg.maxBus === 0
                         ? 'Busplätze ohne Ticket: keine mehr frei. Bitte entferne sie.'
                         : `Busplätze ohne Ticket: nur noch ${this.cfg.maxBus} möglich. Bitte passe deine Auswahl an.`);
                 }
                 return out;
             },
             init() {
                 if (!this.cfg.isRequest) {
                     this.timer = setInterval(() => this.refresh(), 15000);
                     document.addEventListener('visibilitychange', () => this.refresh());
                 }
                 const oldTickets = @js(old('tickets'));
                 const oldBus = @js(old('bus'));
                 if (oldTickets || oldBus) {
                     this.tickets = (oldTickets || []).map((r, i) => this.ticketRow(r, i === 0 && this.cfg.lockOwn && this.isOwn(r)));
                     this.bus = (oldBus || []).map(r => this.busRow(r));
                 } else if (this.cfg.maxTickets > 0) {
                     this.tickets = [this.ticketRow(this.cfg.prefillOwn || this.cfg.lockOwn ? this.cfg.own : {}, this.cfg.lockOwn)];
                 }
             },
             ticketRow(r, lock = false) {
                 return { key: this.key++, lock, first_name: r.first_name ?? '', last_name: r.last_name ?? '', email: r.email ?? '',
                          category_id: Number(r.category_id ?? this.firstAvailable()), is_member: String(r.is_member ?? '1') };
             },
             busRow(r) { return { key: this.key++, first_name: r.first_name ?? '', last_name: r.last_name ?? '', is_member: String(r.is_member ?? '1') } },
             isOwn(r) { return (r.first_name || '').trim().toLowerCase() === this.cfg.own.first_name.toLowerCase() && (r.last_name || '').trim().toLowerCase() === this.cfg.own.last_name.toLowerCase() },
             firstAvailable() { return (this.cfg.categories.find(c => c.available) || this.cfg.categories[0] || {}).id },
             cat(id) { return this.cfg.categories.find(c => c.id === Number(id)) || { name: '', price: 0 } },
             addTicket() { if (this.tickets.length < this.cfg.maxTickets) this.tickets.push(this.ticketRow({})) },
             addBus() { if (this.bus.length < this.cfg.maxBus) this.bus.push(this.busRow({})) },
             extra(r) { return String(r.is_member) === '0' ? this.cfg.surcharge : 0 },
             ticketPrice(r) { return this.cat(r.category_id).price + this.cfg.busPrice + this.extra(r) },
             busPrice(r) { return this.cfg.busPrice + this.extra(r) },
             get ticketSum() { return this.tickets.reduce((a, r) => a + this.ticketPrice(r), 0) },
             get busSum() { return this.bus.reduce((a, r) => a + this.busPrice(r), 0) },
             eur(v) { return Number(v || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }) },
             catLabel(c) {
                 const price = this.eur(c.price + this.cfg.busPrice) + ' inkl. Bus';
                 if (c.free === null) return `${c.name} · ${price}`;
                 if (c.free > 0) return `${c.name} · ${price} · ${c.free} frei`;
                 return `${c.name} · ${price} · ` + (c.available ? 'ausgebucht, Warteliste' : 'ausgebucht');
             },
         }">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-2xl">{{ $title }}</h2>
        @if ($isFollowUp)
            <button type="button" class="btn btn-dark" x-show="!open" @click="open = true">{{ $title }}</button>
        @endif
    </div>

    <div x-show="open" @if ($isFollowUp && ! $hasOldInput && ! $errors->has('booking')) x-cloak @endif>
        <p class="mt-1 text-sm text-zinc-600">
            @if ($booking['isAdvance'])
                Als {{ $membership->advance_access->label() }} kannst du vorab
                {{ $trip->advance_limit === 1 ? 'nur dein eigenes Ticket' : "bis zu {$trip->advance_limit} Tickets für Mitglieder, davon eins auf deinen Namen," }}
                buchen{{ $booking['activeTickets'] > 0 ? ' (noch '.$booking['maxTickets'].' möglich)' : '' }}.
                Weitere Tickets, z. B. für Familie, buchst du regulär ab Buchungsstart.
            @elseif ($booking['allowNonMembers'])
                Restplätze: Jetzt sind auch Tickets für Nichtmitglieder möglich. Jedes Ticket enthält einen Busplatz.
                @if ($trip->non_member_surcharge_cents > 0)
                    Für Nichtmitglieder kostet die Busfahrt {{ \App\Support\Money::format($trip->non_member_surcharge_cents) }} mehr.
                @endif
            @else
                Mitgliederphase: Es können nur Tickets für Mitglieder gebucht werden. Jedes Ticket enthält einen Busplatz.
            @endif
            @unless ($booking['isAdvance'])
                Max. 10 Tickets je Mitglied und Fahrt{{ $booking['activeTickets'] > 0 ? ', davon noch '.$booking['maxTickets'].' möglich' : '' }}; mehr nur auf Anfrage beim Vorstand.
            @endunless
            @if ($booking['isRequest'])
                <br><b>Ohne Kontingent:</b> Du stellst eine Ticketanfrage, der Vorstand teilt die Tickets zu oder sagt ab. Bei Zuteilung bekommst du die Zahlungsaufforderung.
            @endif
        </p>

        @error('booking')
            <p class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
        @enderror
        @if ($errors->any() && ! $errors->has('booking'))
            <p class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">
                Bitte prüfe deine Angaben: {{ $errors->first() }}
            </p>
        @endif

        <form method="POST" action="{{ route('fanclub.trips.book', ['trip' => $trip]) }}" class="mt-4 grid gap-3" novalidate>
            @csrf

            <template x-for="(row, i) in tickets" :key="row.key">
                <div class="rounded-xl border border-zinc-200 p-3">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <b x-text="`Ticket ${i + 1}` + (row.lock ? ' · dein Vorab-Ticket' : '')"></b>
                        <button type="button" class="cursor-pointer text-sm underline" x-show="!row.lock" @click="tickets.splice(i, 1)">Entfernen</button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.6fr_1.4fr_auto]">
                        <label class="label">Vorname
                            <input type="text" class="input" maxlength="100" autocomplete="off" :name="`tickets[${i}][first_name]`" x-model="row.first_name" :readonly="row.lock" required>
                        </label>
                        <label class="label">Nachname
                            <input type="text" class="input" maxlength="100" autocomplete="off" :name="`tickets[${i}][last_name]`" x-model="row.last_name" :readonly="row.lock" required>
                        </label>
                        <label class="label">E-Mail für das digitale Ticket
                            <input type="email" class="input" maxlength="255" autocomplete="off" :name="`tickets[${i}][email]`" x-model="row.email" required>
                        </label>
                        <label class="label">Kategorie
                            <select class="input" :name="`tickets[${i}][category_id]`" x-model.number="row.category_id">
                                <template x-for="c in cfg.categories" :key="c.id">
                                    <option :value="c.id" :disabled="!c.available" :selected="c.id === row.category_id" x-text="catLabel(c)"></option>
                                </template>
                            </select>
                        </label>
                        <label class="label">Mitglied
                            <select class="input" :name="`tickets[${i}][is_member]`" x-model="row.is_member" :disabled="row.lock">
                                <option value="1">Ja</option>
                                <option value="0" :disabled="!cfg.allowNonMembers" x-text="cfg.allowNonMembers ? 'Nein' : 'Nein (ab Freigabe)'"></option>
                            </select>
                            {{-- disabled selects are not submitted --}}
                            <template x-if="row.lock"><input type="hidden" :name="`tickets[${i}][is_member]`" value="1"></template>
                        </label>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600">
                        <span x-text="cat(row.category_id).name"></span> <span x-text="eur(cat(row.category_id).price)"></span>
                        + Bus <span x-text="eur(cfg.busPrice)"></span>
                        <span x-show="extra(row) > 0">+ Aufpreis Nichtmitglied <span x-text="eur(extra(row))"></span></span>
                        = <b x-text="eur(ticketPrice(row))"></b>
                    </p>
                </div>
            </template>

            <template x-for="(row, i) in bus" :key="row.key">
                <div class="rounded-xl border border-zinc-200 p-3">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <b x-text="`Busplatz ${i + 1} (ohne Ticket)`"></b>
                        <button type="button" class="cursor-pointer text-sm underline" @click="bus.splice(i, 1)">Entfernen</button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="label">Vorname
                            <input type="text" class="input" maxlength="100" autocomplete="off" :name="`bus[${i}][first_name]`" x-model="row.first_name" required>
                        </label>
                        <label class="label">Nachname
                            <input type="text" class="input" maxlength="100" autocomplete="off" :name="`bus[${i}][last_name]`" x-model="row.last_name" required>
                        </label>
                        <label class="label">Mitglied
                            <select class="input" :name="`bus[${i}][is_member]`" x-model="row.is_member">
                                <option value="1">Ja</option>
                                <option value="0" :disabled="!cfg.allowNonMembers" x-text="cfg.allowNonMembers ? 'Nein' : 'Nein (ab Freigabe)'"></option>
                            </select>
                        </label>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600">
                        Busplatz <span x-show="extra(row) > 0"><span x-text="eur(cfg.busPrice)"></span> + Aufpreis Nichtmitglied <span x-text="eur(extra(row))"></span> =</span>
                        <b x-text="eur(busPrice(row))"></b>
                    </p>
                </div>
            </template>

            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn" @click="addTicket()" :disabled="tickets.length >= cfg.maxTickets">+ Ticket hinzufügen</button>
                <template x-if="cfg.maxBus > 0 || bus.length > 0">
                    <button type="button" class="btn" @click="addBus()" :disabled="bus.length >= cfg.maxBus" x-text="`+ Busplatz ohne Ticket (${cfg.maxBus} möglich)`"></button>
                </template>
            </div>

            <template x-if="cfg.canWaitlist && tickets.length > 1">
                <fieldset class="grid gap-2 rounded-xl border border-zinc-200 p-3 text-sm">
                    <legend class="px-1 font-semibold">Falls nicht alle Tickets frei sind</legend>
                    <label class="flex items-start gap-3">
                        <input type="radio" name="keep_together" value="1" class="mt-0.5 size-5 flex-none" x-model="keepTogether">
                        <span>Alle Tickets zusammen auf die Warteliste<br><span class="text-zinc-600">Ihr bekommt nur gemeinsam Plätze, z. B. wenn ihr zusammen fahren wollt.</span></span>
                    </label>
                    <label class="flex items-start gap-3">
                        <input type="radio" name="keep_together" value="0" class="mt-0.5 size-5 flex-none" x-model="keepTogether">
                        <span>Freie Tickets vormerken, den Rest auf die Warteliste</span>
                    </label>
                </fieldset>
            </template>

            <h3 class="mt-3 text-xl">Kontakt für Rückfragen (optional)</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="label">E-Mail
                    <input type="email" name="contact_email" class="input" maxlength="255" x-model="contactEmail">
                </label>
                <label class="label">Telefon
                    <input type="tel" name="contact_phone" class="input" maxlength="40" x-model="contactPhone">
                </label>
            </div>
            <p class="text-sm text-zinc-600">Bestätigung und Zahlungsaufforderung gehen an deine Login-E-Mail {{ auth()->user()->email }}.</p>

            <div class="grid gap-1 rounded-xl bg-chalk px-4 py-3">
                <div class="flex justify-between gap-3" x-show="tickets.length">
                    <span x-text="`${tickets.length} ${tickets.length === 1 ? 'Ticket' : 'Tickets'} inkl. Bus`"></span><b x-text="eur(ticketSum)"></b>
                </div>
                <div class="flex justify-between gap-3" x-show="bus.length">
                    <span x-text="`${bus.length} ${bus.length === 1 ? 'Busplatz' : 'Busplätze'} ohne Ticket`"></span><b x-text="eur(busSum)"></b>
                </div>
                <div class="flex justify-between gap-3 border-t border-zinc-300 pt-1 font-display text-2xl font-bold">
                    <span>{{ $booking['isRequest'] ? 'Voraussichtlich' : 'Gesamt' }}</span><span x-text="eur(ticketSum + busSum)"></span>
                </div>
            </div>

            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" name="consent" value="1" class="mt-0.5 size-5 flex-none" @checked(old('consent'))>
                <span>
                    Ich habe die Einwilligung aller Ticketinhaber, ihre Namen und E-Mail-Adressen für die Ticketvergabe weiterzugeben.
                    Die Bestellung ist nach dem Absenden verbindlich und nicht stornierbar.
                </span>
            </label>

            <div aria-live="polite">
                <template x-if="closed">
                    <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900">
                        Die Buchung ist gerade nicht mehr möglich. Bitte lade die Seite neu.
                    </p>
                </template>
                <template x-if="!closed && shortages.length">
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <b>Freie Plätze, aktueller Stand:</b>
                        <template x-for="s in shortages" :key="s"><span class="block" x-text="s"></span></template>
                    </div>
                </template>
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn btn-primary" :disabled="tickets.length + bus.length === 0">
                    {{ $booking['isRequest'] ? 'Anfrage verbindlich senden' : 'Verbindlich bestellen' }}
                </button>
                @if ($isFollowUp)
                    <button type="button" class="btn" @click="open = false">Abbrechen</button>
                @endif
            </div>
        </form>
    </div>
</section>
