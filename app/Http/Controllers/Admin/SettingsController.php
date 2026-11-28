<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fanclub;
use App\Support\Audit;
use App\Support\Money;
use App\Support\TripSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fanclub settings maintained by its admins: defaults for new trips
 * (ticket categories and booking dates relative to the match day).
 */
class SettingsController extends Controller
{
    public function edit(Fanclub $fanclub): View
    {
        $rules = $fanclub->defaultTripSchedule();
        $schedule = collect(TripSchedule::FIELDS)->mapWithKeys(fn (array $def, string $field) => [$field => [
            'mode' => isset($rules[$field]) ? TripSchedule::MODE_RELATIVE : TripSchedule::MODE_NONE,
            'at' => '',
            'days' => $rules[$field]['days'] ?? '',
            'time' => $rules[$field]['time'] ?? '',
        ]])->all();

        return view('admin.settings', [
            'categories' => $fanclub->defaultTripCategories(),
            'schedule' => $schedule,
        ]);
    }

    public function update(Request $request, Fanclub $fanclub): RedirectResponse
    {
        $request->merge([
            'categories' => array_values(array_map(
                fn ($c) => is_array($c) ? [...$c, 'name' => trim((string) ($c['name'] ?? ''))] : $c,
                (array) $request->input('categories', []),
            )),
            // Missing mode = no default for this date
            ...collect(TripSchedule::FIELDS)->keys()
                ->mapWithKeys(fn ($field) => ["{$field}_mode" => $request->input("{$field}_mode", TripSchedule::MODE_NONE)])
                ->all(),
        ]);

        $scheduleRules = [];
        $scheduleAttributes = [];
        foreach (TripSchedule::FIELDS as $field => $def) {
            $scheduleRules["{$field}_mode"] = ['required', Rule::in([TripSchedule::MODE_NONE, TripSchedule::MODE_RELATIVE])];
            $scheduleRules["{$field}_days"] = ['nullable', "required_if:{$field}_mode,relative", 'integer', 'min:0', 'max:'.TripSchedule::MAX_DAYS];
            $scheduleRules["{$field}_time"] = ['nullable', "required_if:{$field}_mode,relative", 'date_format:H:i'];
            $scheduleAttributes["{$field}_mode"] = $def['label'];
            $scheduleAttributes["{$field}_days"] = 'Tage vor dem Spiel';
            $scheduleAttributes["{$field}_time"] = 'Uhrzeit';
        }

        $data = $request->validate([
            'categories' => ['required', 'array', 'min:1', 'max:'.config('trips.max_categories')],
            'categories.*' => ['array'],
            'categories.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'categories.*.quantity' => ['nullable', 'integer', 'min:0', 'max:'.config('trips.max_bus_seats')],
            'categories.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
            ...$scheduleRules,
        ], [
            'categories.*.name.distinct' => 'Jede Kategorie braucht einen eigenen Namen.',
        ], [
            'categories' => 'Kategorien',
            'categories.*.name' => 'Kategoriename',
            'categories.*.quantity' => 'Anzahl',
            'categories.*.price' => 'Ticketpreis',
            ...$scheduleAttributes,
        ]);

        $schedule = [];
        foreach (array_keys(TripSchedule::FIELDS) as $field) {
            if ($data["{$field}_mode"] === TripSchedule::MODE_RELATIVE) {
                $schedule[$field] = ['days' => (int) $data["{$field}_days"], 'time' => $data["{$field}_time"]];
            }
        }
        $this->checkScheduleOrder($schedule);

        $categories = array_map(fn (array $c) => [
            'name' => $c['name'],
            'quantity' => isset($c['quantity']) ? (int) $c['quantity'] : null,
            'price' => isset($c['price']) ? Money::toInput(Money::toCents($c['price'])) : null,
        ], $data['categories']);

        $before = ['default_trip_categories' => $fanclub->defaultTripCategories(), 'default_trip_schedule' => $fanclub->defaultTripSchedule()];
        $after = ['default_trip_categories' => $categories, 'default_trip_schedule' => $schedule];

        $fanclub->update(['settings' => [...($fanclub->settings ?? []), ...$after]]);

        $changes = collect($after)
            ->filter(fn ($value, $key) => $before[$key] !== $value)
            ->map(fn ($value, $key) => ['from' => $before[$key], 'to' => $value])
            ->all();
        if ($changes !== []) {
            Audit::log('settings.updated', $fanclub, $changes);
        }

        return back()->with('status', 'Vorgaben gespeichert. Sie gelten für neu angelegte Fahrten.');
    }

    /**
     * Relative defaults must keep the phase order (checked against an arbitrary match day).
     *
     * @param  array<string, array{days: int, time: string}>  $schedule
     */
    private function checkScheduleOrder(array $schedule): void
    {
        $at = fn (string $field) => isset($schedule[$field])
            ? TripSchedule::resolve('2030-06-15', $schedule[$field]['days'], $schedule[$field]['time'])
            : null;
        $fields = array_keys(TripSchedule::FIELDS);
        $previous = null;

        foreach ($fields as $field) {
            $current = $at($field);
            if ($current !== null && $previous !== null && ! $current->gt($previous[1])) {
                throw ValidationException::withMessages([
                    $field => TripSchedule::FIELDS[$field]['label'].' muss nach „'.TripSchedule::FIELDS[$previous[0]]['label'].'“ liegen.',
                ]);
            }
            if ($current !== null) {
                $previous = [$field, $current];
            }
        }
    }
}
