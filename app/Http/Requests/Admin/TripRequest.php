<?php

namespace App\Http\Requests\Admin;

use App\Enums\AllocationMode;
use App\Enums\TripStatus;
use App\Enums\Venue;
use App\Models\Trip;
use App\Support\Money;
use App\Support\TripSchedule;
use App\Tenancy\CurrentFanclub;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create/update a trip including its ticket categories.
 * Access is checked by the admin middleware of the route group.
 */
class TripRequest extends FormRequest
{
    public const DATETIME_FORMAT = 'Y-m-d\TH:i';

    protected function prepareForValidation(): void
    {
        $categories = $this->input('categories');

        // Resolve each booking date into the absolute field, so the date rules below apply to all modes.
        $schedule = [];
        foreach (array_keys(TripSchedule::FIELDS) as $field) {
            $mode = $this->input("{$field}_mode")
                ?? ($this->filled($field) || ! TripSchedule::isOptional($field) ? TripSchedule::MODE_DATE : TripSchedule::MODE_NONE);
            $schedule["{$field}_mode"] = $mode;

            if ($mode === TripSchedule::MODE_NONE) {
                $schedule[$field] = null;
            } elseif ($mode === TripSchedule::MODE_RELATIVE) {
                $schedule[$field] = TripSchedule::resolve($this->input('match_date'), $this->input("{$field}_days"), $this->input("{$field}_time"))
                    ?->format(self::DATETIME_FORMAT);
            }
        }

        // The form offers one select ("allocation") for mode and waitlist.
        $allocation = is_string($this->input('allocation')) ? AllocationMode::fromOption($this->input('allocation')) : null;

        $this->merge([
            ...$schedule,
            'waitlist_enabled' => $this->boolean('waitlist_enabled'),
            ...($allocation ?? []),
            'categories' => is_array($categories)
                ? array_values(array_map(fn ($c) => is_array($c) ? [...$c, 'name' => trim((string) ($c['name'] ?? ''))] : $c, $categories))
                : $categories,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $datetime = 'date_format:'.self::DATETIME_FORMAT;

        $scheduleRules = [];
        foreach (array_keys(TripSchedule::FIELDS) as $field) {
            $scheduleRules["{$field}_mode"] = ['required', Rule::in(TripSchedule::modes($field))];
            $scheduleRules["{$field}_days"] = ['nullable', "required_if:{$field}_mode,relative", 'integer', 'min:0', 'max:'.TripSchedule::MAX_DAYS];
            $scheduleRules["{$field}_time"] = ['nullable', "required_if:{$field}_mode,relative", 'date_format:H:i'];
        }

        return [
            ...$scheduleRules,
            'opponent' => ['required', 'string', 'max:100'],
            'venue' => ['required', Rule::enum(Venue::class)],
            'match_date' => ['required', 'date_format:Y-m-d'],
            'kickoff_time' => ['nullable', 'date_format:H:i'],
            'meeting_point' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(TripStatus::class)],
            'allocation_mode' => ['required', Rule::enum(AllocationMode::class)],
            'waitlist_enabled' => ['boolean'],

            'bus_seats' => ['required', 'integer', 'min:1', 'max:'.config('trips.max_bus_seats')],
            'bus_price' => ['required', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
            'non_member_surcharge' => ['required', 'numeric', 'min:0', 'max:999.99', 'decimal:0,2'],

            'advance_booking_from' => ['nullable', $datetime, 'before:booking_from'],
            'advance_limit' => ['required', 'integer', 'min:1', 'max:10'],
            'booking_from' => ['required', $datetime],
            'members_only_until' => ['nullable', $datetime, 'after:booking_from', 'before:booking_until'],
            'booking_until' => ['required', $datetime, 'after:booking_from'],

            'categories' => ['required', 'array', 'min:1', 'max:'.config('trips.max_categories')],
            'categories.*' => ['array'],
            'categories.*.id' => ['nullable', 'integer'],
            'categories.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'categories.*.quantity' => ['required', 'integer', 'min:0', 'max:'.config('trips.max_bus_seats')],
            'categories.*.price' => ['required', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $schedule = [];
        foreach (TripSchedule::FIELDS as $field => $def) {
            $schedule["{$field}_mode"] = $def['label'];
            $schedule["{$field}_days"] = 'Tage vor dem Spiel';
            $schedule["{$field}_time"] = 'Uhrzeit';
        }

        return [
            ...$schedule,
            'opponent' => 'Gegner',
            'venue' => 'Spielort',
            'match_date' => 'Spieldatum',
            'kickoff_time' => 'Anstoß',
            'meeting_point' => 'Treffpunkt und Abfahrt',
            'allocation_mode' => 'Vergabemodus',
            'bus_seats' => 'Busplätze gesamt',
            'bus_price' => 'Buspreis',
            'non_member_surcharge' => 'Aufpreis für Nichtmitglieder',
            'advance_booking_from' => 'Vorabbuchung ab',
            'advance_limit' => 'Vorab-Limit',
            'booking_from' => 'Buchungsstart',
            'members_only_until' => 'Mitgliederphase bis',
            'booking_until' => 'Buchungsschluss',
            'categories' => 'Kategorien',
            'categories.*.name' => 'Kategoriename',
            'categories.*.quantity' => 'Anzahl',
            'categories.*.price' => 'Ticketpreis',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $incomplete = collect(TripSchedule::FIELDS)->mapWithKeys(fn (array $def, string $field) => ["{$field}.date_format" => 'Bitte gib Datum und Uhrzeit an.'])->all();

        return [
            ...$incomplete,
            'categories.*.name.distinct' => 'Jede Kategorie braucht einen eigenen Namen.',
            'advance_booking_from.before' => 'Die Vorabbuchung muss vor dem Buchungsstart beginnen.',
            'members_only_until.after' => 'Die Mitgliederphase muss nach dem Buchungsstart enden.',
            'members_only_until.before' => 'Die Mitgliederphase muss vor dem Buchungsschluss enden.',
            'booking_until.after' => 'Der Buchungsschluss muss nach dem Buchungsstart liegen.',
        ];
    }

    /**
     * Checks across fields: bus capacity and booking end before kickoff.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $errors = $validator->errors();

                $this->checkTimeGrid($validator);

                if (! $errors->has('bus_seats') && ! $errors->has('categories') && ! $errors->has('categories.*')) {
                    $tickets = array_sum(array_map(fn ($c) => (int) $c['quantity'], $this->input('categories', [])));
                    $seats = (int) $this->input('bus_seats');

                    if ($tickets > $seats) {
                        $errors->add('categories', "Die Kategorien enthalten {$tickets} Tickets, im Bus sind aber nur {$seats} Plätze. Jedes Ticket enthält einen Busplatz.");
                    }

                    if ($tickets === 0 && $this->input('status') === TripStatus::Published->value) {
                        $errors->add('categories', 'Zum Veröffentlichen braucht die Fahrt mindestens ein Ticket.');
                    }
                }

                if (! $errors->hasAny(['match_date', 'kickoff_time', 'booking_until'])) {
                    $date = CarbonImmutable::createFromFormat('Y-m-d', $this->input('match_date'));
                    $kickoff = $this->input('kickoff_time');
                    $latest = $kickoff === null ? $date->endOfDay() : $date->setTimeFromTimeString($kickoff);
                    $until = CarbonImmutable::createFromFormat(self::DATETIME_FORMAT, $this->input('booking_until'));

                    if ($until->gt($latest)) {
                        $errors->add('booking_until', 'Der Buchungsschluss muss vor dem Anstoß liegen.');
                    }
                }
            },
        ];
    }

    /**
     * Booking dates are in the 30-minute grid. Times stored before the grid existed stay valid until they are changed.
     */
    private function checkTimeGrid(Validator $validator): void
    {
        $trip = $this->route('trip');
        $trip = $trip instanceof Trip ? $trip : null;
        $rules = $trip !== null ? $trip->schedule : app(CurrentFanclub::class)->require()->defaultTripSchedule();

        foreach (array_keys(TripSchedule::FIELDS) as $field) {
            $key = $this->input("{$field}_mode") === TripSchedule::MODE_RELATIVE ? "{$field}_time" : $field;

            if ($validator->errors()->hasAny([$field, $key]) || ! $this->filled($field)) {
                continue;
            }

            $stored = array_filter([$trip?->{$field}?->format('H:i'), $rules[$field]['time'] ?? null]);
            if (! TripSchedule::isAllowedTime($field, substr($this->input($field), 11, 5), $stored)) {
                $validator->errors()->add($key, TripSchedule::gridMessage($field));
            }
        }
    }

    /**
     * Trip columns from the validated input.
     *
     * @return array<string, mixed>
     */
    public function tripAttributes(): array
    {
        $data = $this->validated();
        $datetime = fn (?string $value) => $value === null ? null : CarbonImmutable::createFromFormat(self::DATETIME_FORMAT, $value)->startOfMinute();

        return [
            'opponent' => $data['opponent'],
            'venue' => $data['venue'],
            'match_date' => $data['match_date'],
            'kickoff_time' => $data['kickoff_time'] ?? null,
            'meeting_point' => $data['meeting_point'] ?? null,
            'status' => $data['status'],
            'allocation_mode' => $data['allocation_mode'],
            'waitlist_enabled' => $data['waitlist_enabled'],
            'bus_seats' => (int) $data['bus_seats'],
            'bus_price_cents' => Money::toCents($data['bus_price']),
            'non_member_surcharge_cents' => Money::toCents($data['non_member_surcharge']),
            'advance_booking_from' => $datetime($data['advance_booking_from'] ?? null),
            'advance_limit' => (int) $data['advance_limit'],
            'booking_from' => $datetime($data['booking_from']),
            'members_only_until' => $datetime($data['members_only_until'] ?? null),
            'booking_until' => $datetime($data['booking_until']),
            'schedule' => $this->scheduleRules(),
        ];
    }

    /**
     * Relative rules to store; dates set as absolute values have no rule.
     *
     * @return array<string, array{days: int, time: string}>|null
     */
    private function scheduleRules(): ?array
    {
        $rules = [];

        foreach (array_keys(TripSchedule::FIELDS) as $field) {
            if ($this->validated("{$field}_mode") === TripSchedule::MODE_RELATIVE) {
                $rules[$field] = ['days' => (int) $this->validated("{$field}_days"), 'time' => $this->validated("{$field}_time")];
            }
        }

        return $rules === [] ? null : $rules;
    }

    /**
     * @return list<array{id: int|null, name: string, quantity: int, price_cents: int}>
     */
    public function categoryRows(): array
    {
        return array_map(fn (array $c) => [
            'id' => isset($c['id']) ? (int) $c['id'] : null,
            'name' => $c['name'],
            'quantity' => (int) $c['quantity'],
            'price_cents' => Money::toCents($c['price']),
        ], $this->validated('categories'));
    }
}
