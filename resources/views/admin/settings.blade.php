@php
    $rows = array_values(old('categories', $categories));
    $scheduleState = collect($schedule)->map(fn (array $s, string $field) => [
        'mode' => old("{$field}_mode", $s['mode']),
        'at' => '',
        'days' => old("{$field}_days", $s['days']),
        'time' => (string) old("{$field}_time", $s['time']),
    ])->all();
@endphp
<x-layouts.app title="Einstellungen">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl">Einstellungen</h1>
        <a href="{{ route('fanclub.admin.dashboard') }}" class="text-sm underline">Zurück zur Admin-Übersicht</a>
    </div>

    @if ($errors->any())
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">
            Bitte prüfe die markierten Angaben.
        </p>
    @endif

    <form method="POST" action="{{ route('fanclub.admin.settings.update') }}" novalidate class="mt-6 grid gap-6"
          x-data="{
              rows: @js($rows).map((r, k) => ({ id: null, name: r.name ?? '', quantity: r.quantity ?? '', price: r.price ?? '', key: k })),
              nextKey: 1000,
              errors: @js($errors->getMessages()),
              sched: @js($scheduleState),
              add() { this.rows.push({ id: null, name: '', quantity: '', price: '', key: this.nextKey++ }) },
              remove(i) { this.rows.splice(i, 1) },
              move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; const [r] = this.rows.splice(i, 1); this.rows.splice(j, 0, r) },
              eur(v) { return Number(v || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }) },
          }">
        @csrf @method('PUT')

        <section class="card">
            <h2 class="text-2xl">Ticketkategorien für neue Fahrten</h2>
            <p class="mt-1 mb-4 text-sm text-zinc-600">
                Diese Kategorien sind beim Anlegen einer Fahrt vorausgefüllt und lassen sich dort je Fahrt anpassen.
                Anzahl und Preis sind optional. Bereits angelegte Fahrten ändern sich nicht.
            </p>
            <x-field-error name="categories" />
            @include('admin.partials.category-rows', ['withBus' => false, 'required' => false])
        </section>

        <section class="card grid gap-4">
            <div>
                <h2 class="text-2xl">Buchungstermine für neue Fahrten</h2>
                <p class="mt-1 text-sm text-zinc-600">
                    Termine relativ zum Spieltag, z. B. „14 Tage vor dem Spiel um 19:00 Uhr“. Neue Fahrten übernehmen sie;
                    je Fahrt kannst du sie ändern oder ein festes Datum setzen. Bereits angelegte Fahrten ändern sich nicht.
                </p>
            </div>
            @foreach (\App\Support\TripSchedule::FIELDS as $field => $def)
                @include('admin.partials.schedule-field', ['field' => $field, 'def' => $def, 'withDate' => false])
            @endforeach
        </section>

        <section class="card grid gap-4 sm:grid-cols-4">
            <div class="sm:col-span-4">
                <h2 class="text-2xl">Bankverbindung für Zahlungsaufforderungen</h2>
                <p class="mt-1 text-sm text-zinc-600">
                    Mitglieder überweisen direkt auf dieses Konto des Fanclubs; die Plattform nimmt kein Geld an.
                    Daraus entsteht auch der GiroCode (QR-Code für die Banking-App). Änderungen werden protokolliert,
                    und alle Admins sowie die Kontaktadressen des Fanclubs bekommen sofort eine E-Mail.
                </p>
                @if ($bankLocked)
                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        Support-Sitzung: Die Bankverbindung ist nur lesbar. Ändern kann sie nur ein Admin des Fanclubs selbst.
                    </p>
                @elseif ($singleAdmin)
                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        Du bist der einzige Admin. Wir empfehlen einen zweiten Admin (unter Mitglieder die Rolle „Admin“ vergeben),
                        damit Änderungen an der Bankverbindung jemand mitbekommt.
                    </p>
                @endif
            </div>
            <label class="label sm:col-span-4">
                Kontoinhaber
                <input type="text" name="bank_holder" class="input" maxlength="70" value="{{ old('bank_holder', $bank['holder']) }}" autocomplete="off" @readonly($bankLocked)>
                <x-field-error name="bank_holder" />
            </label>
            <label class="label sm:col-span-3">
                IBAN
                <input type="text" name="bank_iban" class="input font-mono" maxlength="42" value="{{ old('bank_iban', $bank['iban']) }}" autocomplete="off" spellcheck="false" @readonly($bankLocked)>
                <x-field-error name="bank_iban" />
            </label>
            <label class="label">
                BIC (optional)
                <input type="text" name="bank_bic" class="input font-mono" maxlength="15" value="{{ old('bank_bic', $bank['bic']) }}" autocomplete="off" spellcheck="false" @readonly($bankLocked)>
                <x-field-error name="bank_bic" />
            </label>
            <label class="label sm:col-span-2">
                Zahlungsfrist: Tage vor dem Spiel
                <input type="number" name="payment_days_before_match" class="input" min="0" max="60" required value="{{ old('payment_days_before_match', $paymentDays) }}">
                <span class="text-xs">Vorschlag beim Versenden der Zahlungsaufforderung; anpassbar, höchstens bis zum Spieltag.</span>
                <x-field-error name="payment_days_before_match" />
            </label>
            <label class="label sm:col-span-2">
                Aufpreis für Nichtmitglieder € (Vorgabe für neue Fahrten)
                <input type="number" name="non_member_surcharge" class="input" min="0" step="0.01" inputmode="decimal" required value="{{ old('non_member_surcharge', $surcharge) }}">
                <span class="text-xs">Je Ticket und Busplatz einer Person, die nicht Mitglied ist. Je Fahrt änderbar; 0 = kein Aufpreis.</span>
                <x-field-error name="non_member_surcharge" />
            </label>
        </section>

        <section class="card grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <h2 class="text-2xl">Datenschutz</h2>
                <p class="mt-1 text-sm text-zinc-600">
                    Der Fanclub ist Verantwortlicher für die Daten seiner Mitglieder und Bestellungen; die Plattform verarbeitet sie in seinem Auftrag.
                    Diese Angaben erscheinen in der Datenschutzerklärung auf euren Fanclub-Seiten.
                </p>
            </div>
            <label class="label">
                Verantwortlicher (Name des Fanclubs bzw. Vereins)
                <input type="text" name="legal_name" class="input" maxlength="150" value="{{ old('legal_name', $legal['name']) }}" placeholder="z. B. Fanclub Nordtribüne e.V.">
                <x-field-error name="legal_name" />
            </label>
            <label class="label">
                E-Mail-Adresse
                <input type="email" name="legal_email" class="input" maxlength="255" value="{{ old('legal_email', $legal['email']) }}">
                <x-field-error name="legal_email" />
            </label>
            <label class="label">
                Anschrift
                <textarea name="legal_address" rows="3" class="input" maxlength="300">{{ old('legal_address', $legal['address']) }}</textarea>
                <x-field-error name="legal_address" />
            </label>
            <label class="label">
                Datenschutz-Kontakt (optional, z. B. Datenschutzbeauftragter)
                <textarea name="legal_privacy_contact" rows="3" class="input" maxlength="300">{{ old('legal_privacy_contact', $legal['privacy_contact']) }}</textarea>
                <x-field-error name="legal_privacy_contact" />
            </label>
            <label class="label">
                Ticketdaten anonymisieren nach (Monaten nach dem Spiel)
                <input type="number" name="anonymize_after_months" class="input" min="1" max="24" required value="{{ old('anonymize_after_months', $anonymizeMonths) }}">
                <span class="text-xs">Danach sind Namen, E-Mail-Adressen und Kontaktdaten der Bestellungen entfernt; Bestellnummern und Beträge bleiben.</span>
                <x-field-error name="anonymize_after_months" />
            </label>
        </section>

        <section class="card">
            <h2 class="text-2xl">Darstellung</h2>
            <p class="mt-1 mb-4 text-sm text-zinc-600">Farben eurer Fanclub-Seiten. Alle Schemata sind auf gute Lesbarkeit geprüft.</p>
            <x-color-scheme-picker :selected="$colorScheme" />
            <div class="mt-6 border-t border-zinc-200 pt-4">
                <x-logo-upload :fanclub="$fanclub" />
            </div>
        </section>

        <div>
            <button type="submit" class="btn btn-primary">Speichern</button>
        </div>
    </form>
    <x-logo-upload-forms :store-url="route('fanclub.admin.settings.logo.store')" :destroy-url="route('fanclub.admin.settings.logo.destroy')" />
</x-layouts.app>
