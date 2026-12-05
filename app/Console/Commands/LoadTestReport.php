<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Support\LoadTest;
use App\Support\TripOccupancy;
use App\Tenancy\CurrentFanclub;
use Illuminate\Console\Command;

/**
 * After a load test run: bookings per load test trip and the overbooking check
 * (held tickets per category <= quota, tickets + bus-only <= bus seats).
 * Exit code 1 if anything is overbooked.
 */
class LoadTestReport extends Command
{
    protected $signature = 'app:loadtest-report';

    protected $description = 'Buchungen der Lasttest-Fahrten auswerten und auf Überbuchung prüfen';

    public function handle(): int
    {
        if ($reason = LoadTest::refuse()) {
            $this->error($reason);

            return self::FAILURE;
        }

        $overbooked = false;

        foreach (LoadTest::fanclubs() as $fanclub) {
            app(CurrentFanclub::class)->runAs($fanclub, function () use ($fanclub, &$overbooked): void {
                foreach (Trip::query()->with('categories')->get() as $trip) {
                    $occupancy = TripOccupancy::for($trip);
                    $rows = [];

                    foreach ($trip->categories as $category) {
                        $held = $occupancy->held($category);
                        $ok = $held <= $category->quantity;
                        $overbooked = $overbooked || ! $ok;
                        $rows[] = [$category->name, $category->quantity, $held, $occupancy->waitlisted($category), $ok ? 'ok' : 'ÜBERBUCHT'];
                    }

                    $busHeld = $occupancy->heldTickets() + $occupancy->heldBusOnly();
                    $busOk = $busHeld <= $trip->bus_seats;
                    $overbooked = $overbooked || ! $busOk;
                    $rows[] = ['Bus gesamt', $trip->bus_seats, $busHeld, '–', $busOk ? 'ok' : 'ÜBERBUCHT'];

                    $orders = Order::query()->where('trip_id', $trip->id)->count();
                    $items = OrderItem::query()->where('trip_id', $trip->id)->count();
                    $this->line("<info>/{$fanclub->slug}</info> Fahrt {$trip->id}: {$orders} Bestellungen, {$items} Positionen");
                    $this->table(['Kategorie', 'Kontingent', 'belegt', 'Warteliste', 'Prüfung'], $rows);
                }
            });
        }

        if ($overbooked) {
            $this->error('Überbuchung festgestellt.');

            return self::FAILURE;
        }

        $this->info('Keine Überbuchung.');

        return self::SUCCESS;
    }
}
