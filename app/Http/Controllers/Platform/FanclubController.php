<?php

namespace App\Http\Controllers\Platform;

use App\Enums\FanclubStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Mail\FanclubActivatedMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit;
use App\Tenancy\FanclubScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Platform admin: fanclub requests, creating fanclubs and suspending them.
 */
class FanclubController extends Controller
{
    public function index(): View
    {
        $fanclubs = Fanclub::query()
            ->withCount(['memberships' => fn ($q) => $q->withoutGlobalScope(FanclubScope::class)])
            ->orderByRaw("FIELD(status, 'requested', 'active', 'suspended')")
            ->orderBy('name')
            ->get();

        return view('platform.index', ['fanclubs' => $fanclubs]);
    }

    public function create(): View
    {
        return view('platform.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => Fanclub::slugRules(),
            'admin_first_name' => ['required', 'string', 'max:100'],
            'admin_last_name' => ['required', 'string', 'max:100'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
        ], [], [
            'name' => 'Name', 'slug' => 'Adresse (Slug)',
            'admin_first_name' => 'Vorname', 'admin_last_name' => 'Nachname', 'admin_email' => 'E-Mail-Adresse',
        ]);

        $fanclub = DB::transaction(function () use ($data): Fanclub {
            $fanclub = Fanclub::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'status' => FanclubStatus::Active,
                'approved_at' => now(),
            ]);

            $this->addFirstAdmin($fanclub, $data['admin_email'], $data['admin_first_name'], $data['admin_last_name']);
            Audit::log('fanclub.created', $fanclub, ['admin_email' => User::normalizeEmail($data['admin_email'])], $fanclub);

            return $fanclub;
        });

        $this->sendActivatedMail($fanclub, $data['admin_email']);

        return redirect()->route('platform.index')->with('status', "Fanclub „{$fanclub->name}“ angelegt.");
    }

    public function approve(Fanclub $fanclub): RedirectResponse
    {
        abort_unless($fanclub->status === FanclubStatus::Requested && $fanclub->contact_email !== null, 409);

        DB::transaction(function () use ($fanclub): void {
            $fanclub->update(['status' => FanclubStatus::Active, 'approved_at' => now()]);
            $this->addFirstAdmin($fanclub, $fanclub->contact_email, (string) $fanclub->contact_first_name, (string) $fanclub->contact_last_name);
            Audit::log('fanclub.approved', $fanclub, [], $fanclub);
        });

        $this->sendActivatedMail($fanclub, $fanclub->contact_email);

        return back()->with('status', "Fanclub „{$fanclub->name}“ freigeschaltet.");
    }

    public function updateStatus(Request $request, Fanclub $fanclub): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([FanclubStatus::Active->value, FanclubStatus::Suspended->value])],
        ]);

        abort_if($fanclub->status === FanclubStatus::Requested, 409);

        $old = $fanclub->status;
        $fanclub->update(['status' => FanclubStatus::from($data['status'])]);

        if ($old !== $fanclub->status) {
            Audit::log($fanclub->isActive() ? 'fanclub.activated' : 'fanclub.suspended', $fanclub, [], $fanclub);
        }

        return back()->with('status', "Status von „{$fanclub->name}“: {$fanclub->status->label()}.");
    }

    /**
     * Reject an access request: the request and its contact data are deleted.
     */
    public function destroy(Fanclub $fanclub): RedirectResponse
    {
        abort_unless($fanclub->status === FanclubStatus::Requested, 409);

        Audit::log('fanclub.request_rejected', null, ['name' => $fanclub->name, 'slug' => $fanclub->slug]);
        $fanclub->delete();

        return back()->with('status', "Anfrage „{$fanclub->name}“ abgelehnt und gelöscht.");
    }

    private function addFirstAdmin(Fanclub $fanclub, string $email, string $firstName, string $lastName): void
    {
        $user = User::firstOrCreate(
            ['email' => User::normalizeEmail($email)],
            ['first_name' => $firstName, 'last_name' => $lastName],
        );

        // Explicit fanclub_id: allowed without fanclub context.
        Membership::create([
            'fanclub_id' => $fanclub->getKey(),
            'user_id' => $user->getKey(),
            'role' => MembershipRole::Admin,
            'status' => MembershipStatus::Active,
            'approved_at' => now(),
            'approved_by' => auth()->id(),
        ]);
    }

    private function sendActivatedMail(Fanclub $fanclub, string $email): void
    {
        Mail::to($email)->queue(new FanclubActivatedMail(
            fanclubName: $fanclub->name,
            fanclubUrl: route('fanclub.home', ['fanclub' => $fanclub->slug]),
            adminUrl: route('fanclub.admin.dashboard', ['fanclub' => $fanclub->slug]),
        ));
    }
}
