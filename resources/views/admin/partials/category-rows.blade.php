{{--
    Dynamic list of ticket categories (Alpine). Expects in the surrounding x-data:
    rows, errors, add(), remove(i), move(i, d), eur(v) and – with $withBus – busPrice.
    Inputs are posted as categories[i][id|name|quantity|price].
    Variables: $withBus (show price incl. bus), $required (quantity/price required).
--}}
@php
    $withBus ??= false;
    $required ??= true;
@endphp

<div class="grid gap-3">
    <template x-for="(row, i) in rows" :key="row.key">
        <div class="rounded-xl border border-zinc-200 p-3">
            <div class="grid gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-start">
                <input type="hidden" :name="`categories[${i}][id]`" :value="row.id ?? ''">
                <label class="label">
                    Name
                    <input type="text" class="input" maxlength="60" :name="`categories[${i}][name]`" x-model="row.name" required>
                    <span class="error" x-show="errors[`categories.${i}.name`]" x-text="errors[`categories.${i}.name`]?.[0]"></span>
                </label>
                <label class="label">
                    Anzahl Tickets
                    <input type="number" class="input" min="0" inputmode="numeric" :name="`categories[${i}][quantity]`" x-model="row.quantity" @if ($required) required @endif>
                    <span class="error" x-show="errors[`categories.${i}.quantity`]" x-text="errors[`categories.${i}.quantity`]?.[0]"></span>
                </label>
                <label class="label">
                    Ticketpreis € (ohne Bus)
                    <input type="number" class="input" min="0" step="0.01" inputmode="decimal" :name="`categories[${i}][price]`" x-model="row.price" @if ($required) required @endif>
                    <span class="error" x-show="errors[`categories.${i}.price`]" x-text="errors[`categories.${i}.price`]?.[0]"></span>
                </label>
                <div class="flex gap-1 sm:pt-6">
                    <button type="button" class="btn btn-sm" @click="move(i, -1)" :disabled="i === 0" aria-label="Nach oben">↑</button>
                    <button type="button" class="btn btn-sm" @click="move(i, 1)" :disabled="i === rows.length - 1" aria-label="Nach unten">↓</button>
                    <button type="button" class="btn btn-sm" @click="remove(i)" :disabled="rows.length === 1">Entfernen</button>
                </div>
            </div>
            @if ($withBus)
                <p class="mt-2 text-sm text-zinc-600" x-show="row.price !== '' && row.price !== null">
                    <span x-text="eur(row.price)"></span> + Bus <span x-text="eur(busPrice)"></span> =
                    <b x-text="eur(Number(row.price || 0) + Number(busPrice || 0))"></b> je Ticket
                </p>
            @endif
        </div>
    </template>

    <div>
        <button type="button" class="btn" @click="add()" :disabled="rows.length >= {{ (int) config('trips.max_categories') }}">+ Kategorie hinzufügen</button>
    </div>
</div>
