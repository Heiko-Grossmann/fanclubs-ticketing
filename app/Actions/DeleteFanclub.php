<?php

namespace App\Actions;

use App\Enums\FanclubStatus;
use App\Models\Fanclub;
use App\Models\User;
use App\Support\Audit;
use App\Support\FanclubLogo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Deletes a fanclub with all its data (contract end, AVV § 6): trips, categories, orders and items,
 * payment requests, memberships, member list, support sessions and slug redirects go via foreign key
 * cascades; its change log entries are deleted explicitly (they would otherwise stay with fanclub_id null).
 * Accounts without any membership left are deleted too, platform staff accounts never.
 *
 * Only suspended fanclubs can be deleted. A platform-level audit entry without personal data
 * remains as proof of deletion.
 */
class DeleteFanclub
{
    /**
     * @return array{trips: int, orders: int, memberships: int, users: int}
     */
    public function handle(Fanclub $fanclub): array
    {
        if ($fanclub->status !== FanclubStatus::Suspended) {
            throw new LogicException('Only suspended fanclubs can be deleted.');
        }

        return DB::transaction(function () use ($fanclub): array {
            $id = $fanclub->getKey();
            $userIds = DB::table('memberships')->where('fanclub_id', $id)->pluck('user_id');

            $counts = [
                'trips' => DB::table('trips')->where('fanclub_id', $id)->count(),
                'orders' => DB::table('orders')->where('fanclub_id', $id)->count(),
                'memberships' => $userIds->count(),
            ];

            DB::table('audit_logs')->where('fanclub_id', $id)->delete();
            $fanclub->delete();

            $orphans = User::query()
                ->whereIn('id', $userIds)
                ->where('is_platform_admin', false)
                ->where('is_platform_support', false)
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('memberships')->whereColumn('memberships.user_id', 'users.id'))
                ->get(['id', 'email']);

            DB::table('login_codes')->whereIn('email', $orphans->pluck('email'))->delete();
            DB::table('sessions')->whereIn('user_id', $orphans->pluck('id'))->delete();
            $counts['users'] = User::whereIn('id', $orphans->pluck('id'))->delete();

            // Proof of deletion on platform level: the fanclub's name is no personal data.
            Audit::log('platform.fanclub_deleted', null, ['name' => $fanclub->name, 'slug' => $fanclub->slug] + $counts);

            // Uploaded files are not covered by foreign keys.
            DB::afterCommit(fn () => FanclubLogo::deleteFiles($id));

            return $counts;
        });
    }
}
