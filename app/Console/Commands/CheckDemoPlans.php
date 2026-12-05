<?php

namespace App\Console\Commands;

use App\Enums\FanclubPlan;
use App\Enums\FanclubStatus;
use App\Mail\DemoEndingMail;
use App\Models\Fanclub;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Reminds the platform admins of ending demos: 7 days before contract_ends_at and when it is reached.
 * Nothing is locked automatically; switching the plan or suspending stays a manual decision.
 * Sent once per level and end date (fanclubs.settings.demo_notice).
 */
class CheckDemoPlans extends Command
{
    public const DAYS_BEFORE = 7;

    protected $signature = 'app:check-demo-plans';

    protected $description = 'Mail platform admins about demos ending in 7 days or ended';

    public function handle(): int
    {
        $admins = User::query()->where('is_platform_admin', true)->pluck('email');

        Fanclub::query()
            ->where('plan', FanclubPlan::Demo->value)
            ->where('status', FanclubStatus::Active)
            ->whereNotNull('contract_ends_at')
            ->whereDate('contract_ends_at', '<=', today()->addDays(self::DAYS_BEFORE))
            ->get()
            ->each(function (Fanclub $fanclub) use ($admins): void {
                $endsAt = $fanclub->contract_ends_at;
                $level = $endsAt->lte(today()) ? 'ended' : 'soon';
                $settings = $fanclub->settings ?? [];
                $notice = $settings['demo_notice'] ?? null;

                if (is_array($notice) && ($notice['date'] ?? null) === $endsAt->toDateString()
                    && ($notice['level'] === $level || $notice['level'] === 'ended')) {
                    return;
                }

                foreach ($admins as $email) {
                    Mail::to($email)->queue(new DemoEndingMail(
                        fanclubName: $fanclub->name,
                        endsOn: $endsAt->isoFormat('DD.MM.YYYY'),
                        ended: $level === 'ended',
                        platformUrl: route('platform.fanclubs.show', ['fanclub' => $fanclub->slug]),
                    ));
                }

                $settings['demo_notice'] = ['date' => $endsAt->toDateString(), 'level' => $level];
                $fanclub->forceFill(['settings' => $settings])->saveQuietly();
                $this->info("{$fanclub->slug}: {$level}");
            });

        return self::SUCCESS;
    }
}
