<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Enums\TripStatus;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Models\TripCategory;
use App\Support\Audit;
use App\Support\BookingLock;
use App\Support\TripOccupancy;
use App\Tenancy\CurrentFanclub;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a trip with its ticket categories and writes the audit log.
 * Runs inside the current fanclub context (tenant-scoped models).
 */
final class SaveTrip
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{id: int|null, name: string, quantity: int, price_cents: int}>  $categories
     */
    public function handle(?Trip $trip, array $attributes, array $categories): Trip
    {
        $fanclubId = $trip?->fanclub_id ?? app(CurrentFanclub::class)->require()->id;

        return BookingLock::run($fanclubId, function () use ($trip, $attributes, $categories): Trip {
            $isNew = $trip === null;

            if (! $isNew) {
                $this->guardBookedSeats($trip, $attributes, $categories);
            }

            $trip ??= new Trip;
            $trip->fill($attributes);

            $tripChanges = $isNew ? [] : $this->dirtyChanges($trip);
            $categoriesBefore = $isNew ? [] : $this->categorySnapshot($trip);

            $trip->save();
            $this->syncCategories($trip, $categories);

            $categoriesAfter = $this->categorySnapshot($trip);

            if ($isNew) {
                Audit::log('trip.created', $trip, [
                    'opponent' => $trip->opponent,
                    'match_date' => $trip->match_date->toDateString(),
                    'status' => $trip->status->value,
                    'categories' => $categoriesAfter,
                ]);
            } else {
                if ($categoriesBefore !== $categoriesAfter) {
                    $tripChanges['categories'] = ['from' => $categoriesBefore, 'to' => $categoriesAfter];
                }

                if ($tripChanges !== []) {
                    Audit::log('trip.updated', $trip, $tripChanges);
                }

                // A larger quota or a newly enabled waitlist may free seats for waiting tickets.
                app(PromoteWaitlist::class)->handle($trip->load('categories'));
            }

            return $trip->load('categories');
        });
    }

    /**
     * Once a trip has bookings: no going back to draft, no change of allocation mode,
     * no removing categories with items, no quota below the held seats, enough bus-only seats.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{id: int|null, name: string, quantity: int, price_cents: int}>  $rows
     */
    private function guardBookedSeats(Trip $trip, array $attributes, array $rows): void
    {
        $itemCounts = OrderItem::query()->where('trip_id', $trip->id)
            ->whereNotNull('trip_category_id')
            ->selectRaw('trip_category_id, count(*) as total')
            ->groupBy('trip_category_id')
            ->pluck('total', 'trip_category_id');
        $hasItems = OrderItem::query()->where('trip_id', $trip->id)->exists();

        if (! $hasItems) {
            return;
        }

        $errors = [];
        $trip->loadMissing('categories');
        $occupancy = TripOccupancy::for($trip);

        if (($attributes['status'] ?? null) === TripStatus::Draft->value && $trip->status !== TripStatus::Draft) {
            $errors['status'] = 'Die Fahrt hat bereits Buchungen und kann nicht mehr zum Entwurf werden.';
        }

        if (($attributes['allocation_mode'] ?? $trip->allocation_mode->value) !== $trip->allocation_mode->value) {
            $errors['allocation_mode'] = 'Der Vergabemodus lässt sich nach den ersten Buchungen nicht mehr ändern.';
        } elseif ($trip->waitlist_enabled && array_key_exists('waitlist_enabled', $attributes) && ! $attributes['waitlist_enabled']) {
            // Without a waitlist nobody moves up any more: waiting tickets would be stuck.
            $waiting = OrderItem::query()->where('trip_id', $trip->id)->where('status', OrderItemStatus::Waitlisted)->count();
            if ($waiting > 0) {
                $errors['allocation_mode'] = 'Auf der Warteliste '.($waiting === 1 ? 'steht noch 1 Ticket' : "stehen noch {$waiting} Tickets")
                    .'. Teile sie zuerst zu oder sende ihnen eine Absage (Bestellübersicht → „Absage senden“), dann kannst du die Warteliste abschalten.';
            }
        }

        $rowsById = collect($rows)->filter(fn ($r) => $r['id'] !== null)->keyBy('id');
        $categoryErrors = [];

        foreach ($trip->categories as $category) {
            $row = $rowsById->get($category->id);

            if ($row === null && ($itemCounts[$category->id] ?? 0) > 0) {
                $categoryErrors[] = "„{$category->name}“ hat bereits Buchungen und kann nicht entfernt werden.";
            } elseif ($row !== null && $row['quantity'] < $occupancy->held($category)) {
                $categoryErrors[] = "„{$category->name}“: Es sind bereits {$occupancy->held($category)} Plätze vergeben, die Anzahl darf nicht darunter liegen.";
            }
        }

        if ($categoryErrors !== []) {
            $errors['categories'] = implode(' ', $categoryErrors);
        }

        $busSeats = (int) ($attributes['bus_seats'] ?? $trip->bus_seats);
        $quota = array_sum(array_column($rows, 'quantity'));
        if ($busSeats - $quota < $occupancy->heldBusOnly()) {
            $errors['bus_seats'] = "Es sind bereits {$occupancy->heldBusOnly()} Busplätze ohne Ticket gebucht; dafür reichen die Busplätze nicht.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Update rows by id, create new ones, delete removed ones; position follows input order.
     * guardBookedSeats() has made sure that removed categories have no items.
     *
     * @param  list<array{id: int|null, name: string, quantity: int, price_cents: int}>  $rows
     */
    private function syncCategories(Trip $trip, array $rows): void
    {
        $existing = $trip->categories()->get()->keyBy('id');

        // Temporary names avoid unique(trip_id, name) collisions when names are swapped.
        foreach ($rows as $row) {
            if ($row['id'] !== null && $existing->has($row['id'])) {
                $existing[$row['id']]->update(['name' => "__tmp_{$row['id']}"]);
            }
        }

        $removed = $existing->keys()->diff(collect($rows)->pluck('id')->filter());
        TripCategory::query()->whereKey($removed->all())->delete();

        foreach ($rows as $position => $row) {
            $values = [
                'name' => $row['name'],
                'quantity' => $row['quantity'],
                'price_cents' => $row['price_cents'],
                'position' => $position,
            ];

            if ($row['id'] !== null && $existing->has($row['id'])) {
                $existing[$row['id']]->update($values);
            } else {
                $trip->categories()->create($values);
            }
        }

        $trip->unsetRelation('categories');
    }

    /**
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function dirtyChanges(Trip $trip): array
    {
        $changes = [];

        // getDirty() already ignores cast-equivalent values (dates, enums, booleans).
        foreach ($trip->getDirty() as $key => $to) {
            $from = $trip->getRawOriginal($key);

            // kickoff_time has no cast: "15:30" from the form equals "15:30:00" from the database.
            if ($key === 'kickoff_time' && substr((string) $from, 0, 5) === substr((string) $to, 0, 5)) {
                continue;
            }

            $changes[$key] = ['from' => $from, 'to' => $to];
        }

        return $changes;
    }

    /**
     * @return list<string>
     */
    private function categorySnapshot(Trip $trip): array
    {
        return $trip->categories()->get()
            ->map(fn (TripCategory $c) => "{$c->name}: {$c->quantity} × {$c->price_cents} ct")
            ->all();
    }
}
