<?php

namespace App\Http\Controllers\Platform;

use App\Actions\DeleteFanclub;
use App\Enums\FanclubPlan;
use App\Enums\FanclubStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Mail\FanclubActivatedMail;
use App\Mail\FanclubRequestRejectedMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\FanclubSlugRedirect;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit;
use App\Support\ColorSchemes;
use App\Support\FanclubUsage;
use App\Tenancy\CurrentFanclub;
use App\Tenancy\FanclubScope;
use DateTimeInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        $this->ensureNotStaff($data['admin_email'], 'admin_email');

        $fanclub = DB::transaction(function () use ($data): Fanclub {
            $fanclub = Fanclub::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'status' => FanclubStatus::Active,
                'approved_at' => now(),
                ...Fanclub::demoTariff(),
            ]);

            $this->addFirstAdmin($fanclub, $data['admin_email'], $data['admin_first_name'], $data['admin_last_name']);
            Audit::log('fanclub.created', $fanclub, ['admin_email' => User::normalizeEmail($data['admin_email'])], $fanclub);

            return $fanclub;
        });

        $this->sendActivatedMail($fanclub, $data['admin_email'], requested: false);

        return redirect()->route('platform.index')->with('status', "Fanclub „{$fanclub->name}“ angelegt.");
    }

    public function show(Fanclub $fanclub, CurrentFanclub $context): View
    {
        abort_if($fanclub->status === FanclubStatus::Requested, 404);

        $admins = $context->runAs($fanclub, fn () => Membership::query()
            ->where('role', MembershipRole::Admin)
            ->where('status', MembershipStatus::Active)
            ->with('user')
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower((string) $m->user?->full_name))
            ->values());

        $log = AuditLog::query()->forFanclub($fanclub)
            ->where(fn ($q) => $q->where('action', 'like', 'fanclub.%')
                ->orWhere('action', 'like', 'fanclub_admin.%')
                ->orWhere('action', 'like', 'two_factor.%')
                ->orWhere('action', 'like', 'support.%'))
            ->with('user')->latest('id')->limit(30)->get();

        return view('platform.show', [
            'club' => $fanclub->load('slugRedirects'),
            'admins' => $admins,
            'usage' => FanclubUsage::for($fanclub),
            'log' => $log,
        ]);
    }

    public function edit(Fanclub $fanclub): View
    {
        abort_if($fanclub->status === FanclubStatus::Requested, 404);

        return view('platform.edit', ['club' => $fanclub, 'sizes' => config('platform.plan_sizes')]);
    }

    public function update(Request $request, Fanclub $fanclub): RedirectResponse
    {
        abort_if($fanclub->status === FanclubStatus::Requested, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => Fanclub::slugRules($fanclub),
            'plan' => ['required', Rule::in(collect(FanclubPlan::cases())->filter->isAvailable()->map->value->all())],
            'size' => ['required', Rule::in([...array_map('strval', config('platform.plan_sizes')), 'custom'])],
            'member_limit_custom' => ['nullable', 'required_if:size,custom', 'integer', 'min:1', 'max:1000000'],
            'contract_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'color_scheme' => ['nullable', Rule::in(array_keys(ColorSchemes::all()))],
        ], [], [
            'name' => 'Name', 'slug' => 'Adresse (Slug)', 'plan' => 'Tarif', 'size' => 'Größe', 'member_limit_custom' => 'Anzahl Zugänge',
            'contract_ends_at' => 'Vertragsende', 'color_scheme' => 'Farbschema',
        ]);

        $data['member_limit'] = $data['size'] === 'custom' ? (int) $data['member_limit_custom'] : (int) $data['size'];
        unset($data['size'], $data['member_limit_custom']);
        // Switching to the demo without an end date: the demo runs 30 days from today.
        if ($data['plan'] === FanclubPlan::Demo->value && $fanclub->plan !== FanclubPlan::Demo->value && ($data['contract_ends_at'] ?? null) === null) {
            $data['contract_ends_at'] = today()->addDays(FanclubPlan::DEMO_DAYS)->toDateString();
        }
        $scheme = $data['color_scheme'] ?? null;
        unset($data['color_scheme']);
        $oldSlug = $fanclub->slug;

        DB::transaction(function () use ($fanclub, $data, $scheme, $oldSlug): void {
            $oldScheme = $fanclub->colorSchemeKey();
            $fanclub->fill($data);
            $changes = collect($fanclub->getDirty())
                ->map(fn ($to, $key) => ['from' => $this->plain($fanclub->getOriginal($key)), 'to' => $this->plain($fanclub->{$key})])
                ->all();

            if ($scheme !== null && $scheme !== $oldScheme) {
                $fanclub->branding = [...($fanclub->branding ?? []), 'color_scheme' => $scheme];
                $changes['color_scheme'] = ['from' => $oldScheme, 'to' => $scheme];
            }

            if ($changes === []) {
                return;
            }

            $fanclub->save();

            if ($fanclub->slug !== $oldSlug) {
                FanclubSlugRedirect::query()->firstOrCreate(['slug' => $oldSlug], ['fanclub_id' => $fanclub->id]);
                FanclubSlugRedirect::query()->where('fanclub_id', $fanclub->id)->where('slug', $fanclub->slug)->delete();
            }

            Audit::log('fanclub.updated', $fanclub, $changes, $fanclub);
        });

        $message = "„{$fanclub->name}“ gespeichert.";
        if ($fanclub->slug !== $oldSlug) {
            $message .= " Neue Adresse /{$fanclub->slug}; Links auf /{$oldSlug} werden weitergeleitet.";
        }

        return redirect()->route('platform.fanclubs.show', ['fanclub' => $fanclub])->with('status', $message);
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;
    }

    public function approve(Fanclub $fanclub): RedirectResponse
    {
        abort_unless($fanclub->status === FanclubStatus::Requested && $fanclub->contact_email !== null, 409);
        $this->ensureNotStaff($fanclub->contact_email, 'admins');

        DB::transaction(function () use ($fanclub): void {
            $fanclub->update(['status' => FanclubStatus::Active, 'approved_at' => now(), ...($fanclub->plan === null ? Fanclub::demoTariff() : [])]);
            $this->addFirstAdmin($fanclub, $fanclub->contact_email, (string) $fanclub->contact_first_name, (string) $fanclub->contact_last_name);
            Audit::log('fanclub.approved', $fanclub, [], $fanclub);
        });

        $this->sendActivatedMail($fanclub, $fanclub->contact_email, requested: true);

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
     * Reject an access request: the contact person gets a rejection mail (with the optional reason),
     * then the request and its contact data are deleted.
     */
    public function destroy(Request $request, Fanclub $fanclub): RedirectResponse
    {
        abort_unless($fanclub->status === FanclubStatus::Requested, 409);

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:2000']])['reason'] ?? null;
        $reason = filled($reason) ? trim($reason) : null;

        Audit::log('fanclub.request_rejected', null, ['name' => $fanclub->name, 'slug' => $fanclub->slug, 'reason' => $reason]);

        if ($fanclub->contact_email !== null) {
            Mail::to($fanclub->contact_email)->queue(new FanclubRequestRejectedMail(
                fanclubName: $fanclub->name,
                firstName: (string) $fanclub->contact_first_name,
                reason: $reason,
            ));
        }

        $fanclub->delete();

        $mailNote = $fanclub->contact_email !== null ? ' Absage an '.$fanclub->contact_email.' gesendet.' : '';

        return back()->with('status', "Anfrage „{$fanclub->name}“ abgelehnt und gelöscht.{$mailNote}");
    }

    /**
     * Delete a suspended fanclub with all its data (contract end). The platform admin confirms by typing its name.
     */
    public function purge(Request $request, Fanclub $fanclub, DeleteFanclub $delete): RedirectResponse
    {
        abort_if($fanclub->status === FanclubStatus::Requested, 404);

        if ($fanclub->status !== FanclubStatus::Suspended) {
            throw ValidationException::withMessages(['confirm_name' => 'Nur gesperrte Fanclubs können gelöscht werden.']);
        }

        $typed = trim((string) $request->input('confirm_name'));
        if ($typed !== $fanclub->name) {
            throw ValidationException::withMessages(['confirm_name' => 'Der eingetippte Name stimmt nicht mit dem Namen des Fanclubs überein.']);
        }

        $counts = $delete->handle($fanclub);

        return redirect()->route('platform.index')->with('status', sprintf(
            '„%s“ endgültig gelöscht: %d Fahrten, %d Bestellungen, %d Mitgliedschaften, %d Konten ohne weiteren Fanclub.',
            $fanclub->name, $counts['trips'], $counts['orders'], $counts['memberships'], $counts['users'],
        ));
    }

    /**
     * Company accounts of the platform team never become fanclub admins or members.
     */
    private function ensureNotStaff(string $email, string $field): void
    {
        if (User::where('email', User::normalizeEmail($email))->first()?->canProvideSupport()) {
            throw ValidationException::withMessages([$field => 'Das ist ein Konto des Plattform-Teams. Als Fanclub-Admin bitte eine andere Adresse verwenden.']);
        }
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

    /**
     * @param  bool  $requested  true: answer to the contact person's own request; false: created by the platform admin
     */
    private function sendActivatedMail(Fanclub $fanclub, string $email, bool $requested): void
    {
        Mail::mailer($requested ? null : FanclubActivatedMail::unrequestedMailer())->to($email)->queue(new FanclubActivatedMail(
            fanclubName: $fanclub->name,
            fanclubUrl: route('fanclub.home', ['fanclub' => $fanclub->slug]),
            adminUrl: route('fanclub.admin.dashboard', ['fanclub' => $fanclub->slug]),
        ));
    }
}
