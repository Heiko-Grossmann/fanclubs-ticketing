@php
    $rows = array_values(old('categories', $categories));
@endphp
<x-layouts.app title="Einstellungen">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-4xl">Einstellungen</h1>
        <a href="{{ route('fanclub.admin.dashboard') }}" class="text-sm underline">Zurück zur Admin-Übersicht</a>
    </div>

    <form method="POST" action="{{ route('fanclub.admin.settings.update') }}" novalidate class="card mt-6"
          x-data="{
              rows: @js($rows).map((r, k) => ({ id: null, name: r.name ?? '', quantity: r.quantity ?? '', price: r.price ?? '', key: k })),
              nextKey: 1000,
              errors: @js($errors->getMessages()),
              add() { this.rows.push({ id: null, name: '', quantity: '', price: '', key: this.nextKey++ }) },
              remove(i) { this.rows.splice(i, 1) },
              move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; const [r] = this.rows.splice(i, 1); this.rows.splice(j, 0, r) },
              eur(v) { return Number(v || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }) },
          }">
        @csrf @method('PUT')
        <h2 class="text-2xl">Ticketkategorien für neue Fahrten</h2>
        <p class="mt-1 mb-4 text-sm text-zinc-600">
            Diese Kategorien sind beim Anlegen einer Fahrt vorausgefüllt und lassen sich dort je Fahrt anpassen.
            Anzahl und Preis sind optional. Bereits angelegte Fahrten ändern sich nicht.
        </p>
        <x-field-error name="categories" />
        @include('admin.partials.category-rows', ['withBus' => false, 'required' => false])
        <div class="mt-6">
            <button type="submit" class="btn btn-primary">Speichern</button>
        </div>
    </form>
</x-layouts.app>
