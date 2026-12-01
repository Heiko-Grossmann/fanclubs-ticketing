<?php

namespace App\Http\Controllers\Platform;

use App\Enums\FanclubStatus;
use App\Http\Controllers\Controller;
use App\Models\Fanclub;
use App\Models\SupportSession;
use App\Models\User;
use App\Support\SupportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Support area for platform admins and support users: start and end support sessions.
 * Platform admins also manage the support team here.
 */
class SupportController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = (bool) $user->is_platform_admin;

        $active = SupportSession::query()->active()
            ->whereKey($request->session()->get(SupportAccess::SESSION_KEY))
            ->where('user_id', $user->id)
            ->with('fanclub')
            ->first();

        return view('platform.support', [
            'isAdmin' => $isAdmin,
            'active' => $active,
            'fanclubs' => Fanclub::query()->where('status', FanclubStatus::Active)->orderBy('name')->get(),
            'team' => $isAdmin
                ? User::query()->where('is_platform_admin', true)->orWhere('is_platform_support', true)
                    ->orderByDesc('is_platform_admin')->orderBy('last_name')->orderBy('first_name')->get()
                : collect(),
            'sessions' => SupportSession::query()
                ->when(! $isAdmin, fn ($q) => $q->where('user_id', $user->id))
                ->with(['user', 'fanclub'])
                ->latest('started_at')->limit(30)->get(),
            'minutes' => SupportAccess::minutes(),
        ]);
    }

    public function start(Request $request, SupportAccess $support): RedirectResponse
    {
        $data = $request->validate([
            'fanclub_id' => ['required', 'integer', Rule::exists('fanclubs', 'id')->where('status', FanclubStatus::Active->value)],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [], ['fanclub_id' => 'Fanclub', 'reason' => 'Anlass']);

        $fanclub = Fanclub::findOrFail($data['fanclub_id']);
        $support->start($request->user(), $fanclub, trim($data['reason']), $request->session());

        return redirect()->route('fanclub.admin.dashboard', ['fanclub' => $fanclub->slug])
            ->with('status', 'Support-Sitzung gestartet. Alle Aktionen werden im Protokoll des Fanclubs als Support gekennzeichnet.');
    }

    public function end(Request $request, SupportAccess $support): RedirectResponse
    {
        $ended = $support->endFromSession($request->session());

        return redirect()->route('platform.support.index')
            ->with('status', $ended !== null ? "Support-Sitzung für „{$ended->fanclub->name}“ beendet." : 'Keine aktive Support-Sitzung.');
    }
}
