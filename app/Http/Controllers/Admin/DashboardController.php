<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Trip;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $counts = Membership::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $adminCount = Membership::query()
            ->where('role', MembershipRole::Admin)
            ->where('status', MembershipStatus::Active)
            ->count();

        $upcomingTripCount = Trip::query()->whereDate('match_date', '>=', today())->count();

        return view('admin.dashboard', [
            'upcomingTripCount' => $upcomingTripCount,
            'pendingCount' => (int) ($counts[MembershipStatus::Pending->value] ?? 0),
            'activeCount' => (int) ($counts[MembershipStatus::Active->value] ?? 0),
            'adminCount' => $adminCount,
        ]);
    }
}
