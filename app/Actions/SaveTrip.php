<?php

namespace App\Actions;

use App\Models\Trip;
use App\Models\TripCategory;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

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
        return DB::transaction(function () use ($trip, $attributes, $categories): Trip {
            $isNew = $trip === null;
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
            }

            return $trip->load('categories');
        });
    }

    /**
     * Update rows by id, create new ones, delete removed ones; position follows input order.
     *
     * Note for step 4 (bookings): categories with bookings must not be deleted and their
     * quantity must not drop below the booked count. Check that here before deleting.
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
