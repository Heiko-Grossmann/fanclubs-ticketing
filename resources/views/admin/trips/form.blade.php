@php
    use App\Enums\AllocationMode;
    use App\Enums\BookingPhase;
    use App\Enums\BusMode;
    use App\Enums\TripStatus;
    use App\Enums\Venue;
    use App\Support\Money;
    /** @var \App\Models\Trip $trip */
    $isNew = ! $trip->exists;
    $phase = $isNew ? null : $trip->phase();
    $rows = array_values(old('categories', $categories));
    $scheduleState = collect($schedule)->map(fn (array $s, string $field) => [
        'mode' => old("{$field}_mode", $s['mode']),
        // "2027-02-13T18:30"; incomplete input ("2027-02-13T") survives a failed validation
        'date' => strstr((string) old($field, $s['at']).'T', 'T', true),
        'clock' => substr((string) strstr((string) old($field, $s['at']), 'T'), 1, 5),
        'days' => old("{$field}_days", $s['days']),
        'time' => (string) old("{$field}_time", $s['time']),
    ])->all();
@endphp
<x-layouts.app :title="$isNew ? 'Neue Fahrt' : 'Fahrt bearbeiten'">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-4xl">{{ $isNew ? 'Neue Fahrt anlegen' : 'Fahrt bearbeiten' }}</h1>
            @unless ($isNew)
                <p class="mt-1 text-sm text-zinc-600">{{ $trip->opponent }} · <span class="chip">{{ $phase->label() }}</span></p>
            @endunless
        </div>
        <a href="{{ route('fanclub.admin.trips.index') }}" class="text-sm underline">Zurück zu den Fahrten</a>
    </div>

    @error('trip')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror

    @if ($errors->any() && ! $errors->has('trip'))
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">
            Bitte prüfe die markierten Angaben.
        </p>
    @endif

    @if ($phase === BookingPhase::Members)
        <div class="card mt-6 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm">
                Mitgliederphase läuft.
                {{ $trip->members_only_until ? 'Automatische Freigabe für Nichtmitglieder am '.$trip->members_only_until->isoFormat('dd DD.MM. HH:mm').' Uhr.' : 'Keine automatische Freigabe für Nichtmitglieder eingestellt.' }}
            </p>
            <form method="POST" action="{{ route('fanclub.admin.trips.open-non-members', ['trip' => $trip]) }}"
                  data-confirm="Restplätze jetzt für Nichtmitglieder freigeben? Das lässt sich nicht rückgängig machen." data-confirm-ok="Freigeben">
                @csrf
                <button type="submit" class="btn btn-dark">Jetzt für Nichtmitglieder freigeben</button>
            </form>
        </div>
    @endif

    <form method="POST" novalidate
          action="{{ $isNew ? route('fanclub.admin.trips.store') : route('fanclub.admin.trips.update', ['trip' => $trip]) }}"
          class="mt-6 grid gap-6"
          x-data="{
              rows: @js($rows).map((r, k) => ({ id: r.id ?? null, name: r.name ?? '', quantity: r.quantity ?? '', price: r.price ?? '', key: k })),
              nextKey: 1000,
              errors: @js($errors->getMessages()),
              busPrice: @js(old('bus_price', Money::toInput($trip->bus_price_cents))),
              busSeats: @js(old('bus_seats', $trip->bus_seats)),
              add() { this.rows.push({ id: null, name: '', quantity: '', price: '', key: this.nextKey++ }) },
              remove(i) { this.rows.splice(i, 1) },
              move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; const [r] = this.rows.splice(i, 1); this.rows.splice(j, 0, r) },
              eur(v) { return Number(v || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }) },
              get tickets() { return this.rows.reduce((a, r) => a + (parseInt(r.quantity) || 0), 0) },
              get busOnly() { return (parseInt(this.busSeats) || 0) - this.tickets },
              matchDate: @js(old('match_date', $trip->match_date?->toDateString() ?? '')),
              sched: @js($scheduleState),
              full: [],
              fullDay: null,
              isoDay(d) { return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}` },
              startDay() {
                  const s = this.sched.booking_from;
                  if (s.mode === 'date') return s.date;
                  if (!this.matchDate || s.days === '' || s.days === null) return '';
                  const d = new Date(this.matchDate + 'T12:00');
                  d.setDate(d.getDate() - Number(s.days));
                  return isNaN(d) ? '' : this.isoDay(d);
              },
              async loadFull(day) {
                  if (day === this.fullDay) return;
                  this.fullDay = day;
                  this.full = [];
                  if (!/^\d{4}-\d{2}-\d{2}$/.test(day)) return;
                  try {
                      const url = @js(route('fanclub.admin.trips.start-times', array_filter(['fahrt' => $trip->id])));
                      const res = await fetch(url + (url.includes('?') ? '&' : '?') + 'datum=' + day, { headers: { Accept: 'application/json' } });
                      const full = res.ok ? (await res.json()).full : [];
                      if (day === this.fullDay) this.full = full;
                  } catch { /* only a hint, the server checks when saving */ }
              },
              preview(field) {
                  const s = this.sched[field];
                  if (!this.matchDate || s.days === '' || s.days === null || !/^\d{2}:\d{2}$/.test(s.time || '')) return 'Spieldatum, Tage und Uhrzeit angeben';
                  const d = new Date(this.matchDate + 'T' + s.time);
                  d.setDate(d.getDate() - Number(s.days));
                  return '= ' + d.toLocaleString('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) + ' Uhr';
              },
          }">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        <section class="card grid gap-4 sm:grid-cols-4">
            <h2 class="text-2xl sm:col-span-4">Spiel</h2>
            <label class="label sm:col-span-2">
                Gegner
                <input type="text" name="opponent" class="input" maxlength="100" required value="{{ old('opponent', $trip->opponent) }}">
                <x-field-error name="opponent" />
            </label>
            <label class="label">
                Spielort
                <select name="venue" class="input">
                    @foreach (Venue::cases() as $venue)
                        <option value="{{ $venue->value }}" @selected(old('venue', $trip->venue?->value ?? Venue::Home->value) === $venue->value)>{{ $venue->label() }}</option>
                    @endforeach
                </select>
                <x-field-error name="venue" />
            </label>
            <label class="label">
                Status
                <select name="status" class="input">
                    <option value="{{ TripStatus::Draft->value }}" @selected(old('status', $trip->status?->value ?? 'draft') === 'draft')>Entwurf (für Mitglieder unsichtbar)</option>
                    <option value="{{ TripStatus::Published->value }}" @selected(old('status', $trip->status?->value) === 'published')>Veröffentlicht</option>
                </select>
                <x-field-error name="status" />
            </label>
            <label class="label">
                Spieldatum
                <input type="date" name="match_date" class="input" required x-model="matchDate" value="{{ old('match_date', $trip->match_date?->toDateString()) }}">
                <x-field-error name="match_date" />
            </label>
            <label class="label">
                Anstoß (leer = noch offen)
                <input type="time" name="kickoff_time" class="input" value="{{ old('kickoff_time', $trip->kickoffLabel()) }}">
                <x-field-error name="kickoff_time" />
            </label>
            <label class="label sm:col-span-2">
                Treffpunkt und Abfahrt
                <input type="text" name="meeting_point" class="input" maxlength="255" placeholder="z. B. Busbahnhof, Abfahrt 08:45 Uhr" value="{{ old('meeting_point', $trip->meeting_point) }}">
                <x-field-error name="meeting_point" />
            </label>
        </section>

        <section class="card grid gap-4">
            <div>
                <h2 class="text-2xl">Buchungstermine</h2>
                <p class="mt-1 text-sm text-zinc-600">
                    Ablauf: Vorabbuchung → Buchungsstart für alle Mitglieder → Freigabe der Restplätze für Nichtmitglieder → Buchungsschluss (spätestens zum Anstoß).
                    Termine „vor dem Spiel“ verschieben sich beim Speichern mit, wenn sich das Spieldatum ändert. Uhrzeiten gibt es im 30-Minuten-Takt.
                </p>
                @if ($trip->opened_for_non_members_at)
                    <p class="mt-1 text-sm"><b>Manuell für Nichtmitglieder freigegeben am {{ $trip->opened_for_non_members_at->isoFormat('dd DD.MM. HH:mm') }} Uhr.</b></p>
                @endif
            </div>

            @foreach (\App\Support\TripSchedule::FIELDS as $field => $def)
                @include('admin.partials.schedule-field', ['field' => $field, 'def' => $def, 'withDate' => true])
                @if ($field === 'advance_booking_from')
                    <label class="label max-w-xs" x-show="sched.advance_booking_from.mode !== 'none'">
                        Vorab-Limit je Person (Tickets)
                        <input type="number" name="advance_limit" class="input" min="1" max="10" required value="{{ old('advance_limit', $trip->advance_limit ?? 1) }}">
                        <x-field-error name="advance_limit" />
                    </label>
                @endif
            @endforeach
        </section>

        <section class="card grid gap-4 sm:grid-cols-4">
            <h2 class="text-2xl sm:col-span-4">Vergabe und Bus</h2>
            @php
                $allocationOptions = AllocationMode::options();
                $allocation = old('allocation', AllocationMode::optionFor($trip->allocation_mode ?? AllocationMode::Quota, (bool) $trip->waitlist_enabled));
            @endphp
            <div class="label sm:col-span-4" x-data="{ allocation: @js($allocation), hints: @js(array_map(fn ($o) => $o[1], $allocationOptions)) }">
                <span class="flex items-center gap-2">
                    <label for="allocation">Vergabemodus</label>
                    <x-info-tip>Bei (Top-)Spielen mit zu erwartend hoher Nachfrage empfehlen wir die Vergabe ohne Kontingent.</x-info-tip>
                </span>
                <select id="allocation" name="allocation" class="input sm:max-w-md" x-model="allocation">
                    @foreach ($allocationOptions as $key => [$optionLabel])
                        <option value="{{ $key }}" @selected($allocation === $key)>{{ $optionLabel }}</option>
                    @endforeach
                </select>
                <span class="text-sm font-normal text-zinc-600" x-text="hints[allocation]">{{ $allocationOptions[$allocation][1] ?? '' }}</span>
                <x-field-error name="allocation_mode" />
            </div>
            <label class="label">
                Busplätze gesamt
                <input type="number" name="bus_seats" class="input" min="1" required x-model="busSeats">
                <x-field-error name="bus_seats" />
            </label>
            <label class="label">
                Buspreis je Person €
                <input type="number" name="bus_price" class="input" min="0" step="0.01" inputmode="decimal" required x-model="busPrice">
                <x-field-error name="bus_price" />
            </label>
            <label class="label">
                <span title="Je Ticket und Busplatz einer Person, die nicht Mitglied ist. 0 = kein Aufpreis.">Aufpreis Nichtmitglied €</span>
                <input type="number" name="non_member_surcharge" class="input" min="0" step="0.01" inputmode="decimal" required
                       value="{{ old('non_member_surcharge', Money::toInput($trip->non_member_surcharge_cents ?? 0)) }}">
                <x-field-error name="non_member_surcharge" />
            </label>
            <label class="label sm:col-span-2">
                Busmodus
                <select class="input" disabled>
                    <option>{{ BusMode::BusRequired->label() }} (später wählbar)</option>
                </select>
            </label>
        </section>

        <section class="card">
            <h2 class="text-2xl">Ticketkategorien</h2>
            <p class="mt-1 mb-4 text-sm text-zinc-600">Reihenfolge wie hier angezeigt. Jedes Ticket enthält einen Busplatz.</p>
            <x-field-error name="categories" />
            @include('admin.partials.category-rows', ['withBus' => true, 'required' => true])
            <p class="mt-4 text-sm" :class="busOnly < 0 ? 'error' : 'text-zinc-600'">
                <span x-text="tickets"></span> Tickets ·
                <span x-show="busOnly >= 0"><span x-text="busOnly"></span> Busplätze ohne Ticket („Nur Bus“)</span>
                <span x-show="busOnly < 0">Es fehlen <span x-text="-busOnly"></span> Busplätze.</span>
            </p>
        </section>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="btn btn-primary">Speichern</button>
            <a href="{{ route('fanclub.admin.trips.index') }}" class="btn">Abbrechen</a>
            @unless ($isNew)
                <a href="{{ route('fanclub.admin.trips.orders', ['trip' => $trip]) }}" class="btn">Bestellungen</a>
                <a href="{{ route('fanclub.trips.show', ['trip' => $trip]) }}" class="btn">Ansicht für Mitglieder</a>
            @endunless
        </div>
    </form>

    @if (! $isNew && $trip->status === TripStatus::Draft)
        <form method="POST" action="{{ route('fanclub.admin.trips.destroy', ['trip' => $trip]) }}" class="mt-8"
              data-confirm="Diesen Entwurf endgültig löschen?" data-confirm-ok="Löschen" data-confirm-danger>
            @csrf @method('DELETE')
            <button type="submit" class="cursor-pointer text-sm text-red-700 underline">Entwurf löschen</button>
        </form>
    @endif
</x-layouts.app>
