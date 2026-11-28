<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fanclub;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Fanclub settings maintained by its admins (currently: default trip categories).
 */
class SettingsController extends Controller
{
    public function edit(Fanclub $fanclub): View
    {
        return view('admin.settings', ['categories' => $fanclub->defaultTripCategories()]);
    }

    public function update(Request $request, Fanclub $fanclub): RedirectResponse
    {
        $request->merge([
            'categories' => array_values(array_map(
                fn ($c) => is_array($c) ? [...$c, 'name' => trim((string) ($c['name'] ?? ''))] : $c,
                (array) $request->input('categories', []),
            )),
        ]);

        $data = $request->validate([
            'categories' => ['required', 'array', 'min:1', 'max:'.config('trips.max_categories')],
            'categories.*' => ['array'],
            'categories.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'categories.*.quantity' => ['nullable', 'integer', 'min:0', 'max:'.config('trips.max_bus_seats')],
            'categories.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
        ], [
            'categories.*.name.distinct' => 'Jede Kategorie braucht einen eigenen Namen.',
        ], [
            'categories' => 'Kategorien',
            'categories.*.name' => 'Kategoriename',
            'categories.*.quantity' => 'Anzahl',
            'categories.*.price' => 'Ticketpreis',
        ]);

        $before = $fanclub->defaultTripCategories();
        $after = array_map(fn (array $c) => [
            'name' => $c['name'],
            'quantity' => isset($c['quantity']) ? (int) $c['quantity'] : null,
            'price' => isset($c['price']) ? Money::toInput(Money::toCents($c['price'])) : null,
        ], $data['categories']);

        $fanclub->update(['settings' => [...($fanclub->settings ?? []), 'default_trip_categories' => $after]]);

        if ($before !== $after) {
            Audit::log('settings.updated', $fanclub, ['default_trip_categories' => ['from' => $before, 'to' => $after]]);
        }

        return back()->with('status', 'Vorgaben gespeichert. Sie gelten für neu angelegte Fahrten.');
    }
}
