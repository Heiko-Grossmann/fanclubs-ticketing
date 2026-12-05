<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdvanceAccess;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Mail\MembershipApprovedMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Support\Audit;
use App\Support\MemberLimit;
use App\Support\MemberMatcher;
use App\Tenancy\CurrentFanclub;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fanclub admin: approve registrations, set role and early booking entitlement.
 * All queries are tenant-scoped; {membership} of another fanclub resolves to 404.
 */
class MemberController extends Controller
{
    public function index(Request $request): View
    {
        $status = MembershipStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('q'));

        $pending = Membership::query()
            ->with('user')
            ->where('status', MembershipStatus::Pending)
            ->oldest()
            ->get();

        $members = Membership::query()
            ->with('user')
            ->where('status', '!=', MembershipStatus::Pending)
            ->when($status !== null && $status !== MembershipStatus::Pending, fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->whereHas('user', fn (Builder $u) => $u->where(fn (Builder $w) => $w
                    ->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like)));
            })
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->select('memberships.*')
            ->paginate(50)
            ->withQueryString();

        // Suggest the member flag for registrations whose name is on the member list.
        $matcher = MemberMatcher::forCurrentFanclub();
        $pendingMatches = $pending->mapWithKeys(fn (Membership $m) => [
            $m->id => $matcher->isEmpty() ? null : $matcher->match($m->user->first_name, $m->user->last_name),
        ]);

        return view('admin.members', [
            'pending' => $pending,
            'pendingMatches' => $pendingMatches,
            'members' => $members,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function update(Request $request, Fanclub $fanclub, Membership $membership): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::enum(MembershipStatus::class)->except([MembershipStatus::Pending])],
            'role' => ['sometimes', Rule::enum(MembershipRole::class)],
            'advance_access' => ['sometimes', Rule::enum(AdvanceAccess::class)],
            'is_club_member' => ['sometimes', 'boolean'],
            // roles as checkboxes: admin maps to the role, treasurer is a separate flag (never implied by admin)
            'is_admin' => ['sometimes', 'boolean'],
            'is_treasurer' => ['sometimes', 'boolean'],
        ]);

        $actor = $request->user();
        $before = [
            'status' => $membership->status,
            'role' => $membership->role,
            'is_treasurer' => $membership->is_treasurer,
            'advance_access' => $membership->advance_access,
            'is_club_member' => $membership->is_club_member,
        ];
        $newStatus = isset($data['status']) ? MembershipStatus::from($data['status']) : $membership->status;
        $newRole = match (true) {
            isset($data['is_admin']) => $data['is_admin'] ? MembershipRole::Admin : MembershipRole::Member,
            isset($data['role']) => MembershipRole::from($data['role']),
            default => $membership->role,
        };

        $changesOwnAccess = $membership->user_id === $actor->getKey()
            && ($newStatus !== $before['status'] || $newRole !== $before['role']);
        if ($changesOwnAccess) {
            throw ValidationException::withMessages(['membership' => 'Deine eigene Rolle und deinen Status kann nur ein anderer Admin ändern.']);
        }

        // Re-activating a blocked or rejected access takes a place in the tariff again.
        $freed = [MembershipStatus::Blocked, MembershipStatus::Rejected];
        if (in_array($before['status'], $freed, true) && ! in_array($newStatus, $freed, true)
            && MemberLimit::isFull(app(CurrentFanclub::class)->require())) {
            throw ValidationException::withMessages(['membership' => 'Alle Zugänge eures Tarifs sind belegt. Sperre zuerst einen anderen Zugang oder erweitere den Tarif beim Plattform-Betreiber.']);
        }

        DB::transaction(function () use ($membership, $data, $newStatus, $newRole, $before, $actor): void {
            $losesAdmin = $membership->isActiveAdmin()
                && ($newStatus !== MembershipStatus::Active || $newRole !== MembershipRole::Admin);

            if ($losesAdmin) {
                $otherAdmins = Membership::query()
                    ->whereKeyNot($membership->getKey())
                    ->where('role', MembershipRole::Admin)
                    ->where('status', MembershipStatus::Active)
                    ->lockForUpdate()
                    ->count();

                if ($otherAdmins === 0) {
                    throw ValidationException::withMessages(['membership' => 'Der Fanclub braucht mindestens einen aktiven Admin.']);
                }
            }

            $membership->status = $newStatus;
            $membership->role = $newRole;
            if (isset($data['advance_access'])) {
                $membership->advance_access = AdvanceAccess::from($data['advance_access']);
            }
            if (isset($data['is_treasurer'])) {
                $membership->is_treasurer = (bool) $data['is_treasurer'];
            }
            if (isset($data['is_club_member'])) {
                $membership->is_club_member = (bool) $data['is_club_member'];
            }

            if ($newStatus === MembershipStatus::Active && $before['status'] === MembershipStatus::Pending) {
                $membership->approved_at = now();
                $membership->approved_by = $actor->getKey();
            }
            $membership->rejected_at = $newStatus === MembershipStatus::Rejected
                ? ($membership->rejected_at ?? now())
                : null;

            $membership->save();
        });

        $changes = collect($before)
            ->filter(fn ($old, $field) => $old !== $membership->{$field})
            ->map(fn ($old, $field) => [
                'from' => $old instanceof BackedEnum ? $old->value : $old,
                'to' => $membership->{$field} instanceof BackedEnum ? $membership->{$field}->value : $membership->{$field},
            ])
            ->all();

        if ($changes !== []) {
            $approved = $before['status'] === MembershipStatus::Pending && $membership->status === MembershipStatus::Active;
            Audit::log($approved ? 'membership.approved' : 'membership.updated', $membership, $changes);

            if ($approved) {
                Mail::to($membership->user->email)->queue(new MembershipApprovedMail(
                    fanclubName: $fanclub->name,
                    loginUrl: route('fanclub.login', ['fanclub' => $fanclub->slug]),
                ));
            }
        }

        return back()->with('status', 'Gespeichert: '.$membership->user->full_name.'.');
    }
}
