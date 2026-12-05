<?php

namespace App\Console\Commands;

use App\Actions\DeleteFanclub;
use App\Enums\FanclubStatus;
use App\Support\LoadTest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Deletes all load test fanclubs with their data and accounts (via DeleteFanclub)
 * and the session CSV. Never in production.
 */
class LoadTestCleanup extends Command
{
    protected $signature = 'app:loadtest-cleanup {--output= : Pfad der Sitzungs-CSV, falls abweichend}';

    protected $description = 'Lasttest-Fanclubs samt Daten, Konten und Sitzungs-CSV löschen (nie in Produktion)';

    public function handle(DeleteFanclub $deleteFanclub): int
    {
        if ($reason = LoadTest::refuse()) {
            $this->error($reason);

            return self::FAILURE;
        }

        foreach (LoadTest::fanclubs() as $fanclub) {
            $fanclub->update(['status' => FanclubStatus::Suspended]);
            $counts = $deleteFanclub->handle($fanclub);
            $this->info("/{$fanclub->slug} gelöscht: ".collect($counts)->map(fn ($n, $k) => "{$k} {$n}")->implode(', '));
        }

        $path = $this->option('output') ?: storage_path('app/private/loadtest/sessions.csv');
        if (File::exists($path)) {
            File::delete($path);
            $this->info("{$path} gelöscht.");
        }

        return self::SUCCESS;
    }
}
