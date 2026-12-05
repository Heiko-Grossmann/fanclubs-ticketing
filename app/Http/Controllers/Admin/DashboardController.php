<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\SupportSession;
use App\Models\Trip;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentFanclub $current): View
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

        // Platform-level records: filter by fanclub explicitly (no tenant scope).
        $supportSessions = SupportSession::query()
            ->where('fanclub_id', $current->id())
            ->with('user')
            ->latest('started_at')
            ->limit(10)
            ->get();

        return view('admin.dashboard', [
            'supportSessions' => $supportSessions,
            'upcomingTripCount' => $upcomingTripCount,
            'pendingCount' => (int) ($counts[MembershipStatus::Pending->value] ?? 0),
            'activeCount' => (int) ($counts[MembershipStatus::Active->value] ?? 0),
            'adminCount' => $adminCount,
            'isTreasurer' => OrderController::isTreasurer($request),
        ]);
    }
}
