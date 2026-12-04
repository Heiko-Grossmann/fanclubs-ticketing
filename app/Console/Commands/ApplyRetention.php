<?php

namespace App\Console\Commands;

use App\Actions\AnonymizeTrip;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Trip;
use Illuminate\Console\Command;

/**
 * Deletion concept (runs daily via the scheduler):
 * - ticket data of past trips is anonymized N months after the match (fanclub setting, default 3),
 * - personal details in the change log are removed after 90 days (entries stay one year, see AuditLog::prunable()),
 * - database dumps from deploys are deleted after 30 days (config platform.deploy_backups).
 * Rejected registrations and login codes are handled by model:prune.
 */
class ApplyRetention extends Command
{
    public const AUDIT_DETAILS_DAYS = 90;

    /**
     * Change log entries whose details may contain personal data (names, e-mails, contact data,
     * account holder). Every action must be listed here or in NON_PERSONAL_AUDIT_ACTIONS
     * (enforced by tests/Feature/AuditRetentionCoverageTest.php).
     */
    public const PERSONAL_AUDIT_PREFIXES = [
        'order.', 'order_item.', 'membership.', 'member_list.', 'fanclub_admin.', 'support.', 'platform_support.',
        'fanclub.', 'two_factor.', 'settings.',
    ];

    /** Actions whose details never contain personal data; they keep their details for the full year. */
    public const NON_PERSONAL_AUDIT_ACTIONS = [
        'trip.anonymized', 'trip.created', 'trip.updated', 'trip.deleted', 'trip.exported', 'trip.opened_for_non_members',
        'platform_admin.granted', 'platform.fanclub_deleted',
    ];

    protected $signature = 'app:apply-retention';

    protected $description = 'Anonymisiert Ticketdaten vergangener Fahrten, entfernt personenbezogene Details aus dem Änderungsprotokoll und löscht alte Deploy-Dumps';

    public function handle(AnonymizeTrip $anonymize): int
    {
        $trips = 0;

        foreach (Fanclub::query()->cursor() as $fanclub) {
            $cutoff = today()->subMonths($fanclub->anonymizeAfterMonths());

            Trip::acrossFanclubs()
                ->where('fanclub_id', $fanclub->id)
                ->whereNull('anonymized_at')
                ->whereDate('match_date', '<', $cutoff)
                ->lazyById()
                ->each(function (Trip $trip) use ($anonymize, &$trips): void {
                    $anonymize->handle($trip);
                    $trips++;
                });
        }

        $details = AuditLog::query()
            ->whereNotNull('data')
            ->where('created_at', '<', now()->subDays(self::AUDIT_DETAILS_DAYS))
            ->where(function ($q): void {
                foreach (self::PERSONAL_AUDIT_PREFIXES as $prefix) {
                    $q->orWhere('action', 'like', $prefix.'%');
                }
            })
            ->update(['data' => null]);

        $dumps = $this->deleteOldDeployDumps();

        $this->info("{$trips} Fahrten anonymisiert, Details von {$details} Protokolleinträgen entfernt, {$dumps} alte Deploy-Dumps gelöscht.");

        return self::SUCCESS;
    }

    /**
     * Deletes database dumps from deploy/deploy.sh older than platform.deploy_backups.days, including the newest one:
     * they only serve a rollback right after a deploy, the Plesk backup covers everything else. Only files named
     * like the dumps (<time>-before-<release>.sql.gz) directly in that directory are touched.
     */
    private function deleteOldDeployDumps(): int
    {
        $directory = (string) config('platform.deploy_backups.path');

        if ($directory === '' || ! is_dir($directory)) {
            return 0;
        }

        $cutoff = now()->subDays((int) config('platform.deploy_backups.days'))->getTimestamp();
        $deleted = 0;

        foreach (glob(rtrim($directory, '/').'/*-before-*.sql.gz') ?: [] as $file) {
            if (is_file($file) && ! is_link($file) && filemtime($file) < $cutoff && unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
