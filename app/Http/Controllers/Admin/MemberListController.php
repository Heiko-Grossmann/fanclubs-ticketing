<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ActivateListedMembers;
use App\Actions\SendMemberWelcomeMails;
use App\Http\Controllers\Controller;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Models\User;
use App\Support\Audit;
use App\Support\BookingLock;
use App\Support\MemberListImport;
use App\Support\MemberMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Official member list of the fanclub: names for the member check of tickets,
 * optional e-mail addresses that are activated as members without approval.
 */
class MemberListController extends Controller
{
    public function __construct(
        private readonly ActivateListedMembers $activate,
        private readonly SendMemberWelcomeMails $welcome,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $entries = MemberListEntry::query()
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.member-list', [
            'entries' => $entries,
            'total' => MemberListEntry::query()->count(),
            'withEmail' => MemberListEntry::query()->whereNotNull('email')->count(),
            'notWelcomed' => $this->welcome->recipients()->count(),
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'welcome' => ['nullable', 'boolean'],
        ], [], ['first_name' => 'Vorname', 'last_name' => 'Nachname', 'email' => 'E-Mail-Adresse']);

        $email = filled($data['email'] ?? null) ? User::normalizeEmail($data['email']) : null;
        $key = MemberMatcher::key($data['first_name'], $data['last_name']);

        if (MemberListEntry::query()->where('name_key', $key)->exists()) {
            throw ValidationException::withMessages(['first_name' => 'Dieser Name steht schon auf der Liste.']);
        }
        if ($email !== null && MemberListEntry::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Diese E-Mail-Adresse steht schon auf der Liste.']);
        }

        $entry = MemberListEntry::create([...$data, 'email' => $email]);
        Audit::log('member_list.added', $entry, array_filter(['name' => $entry->fullName(), 'email' => $email]));

        $message = "„{$entry->fullName()}“ hinzugefügt";
        if ($email !== null) {
            if ($this->activate->forEmails([$email]) > 0) {
                $message .= ', bestehendes Konto freigeschaltet';
            }
            if ($request->boolean('welcome') && $this->welcome->handle([$email]) > 0) {
                $message .= ', Begrüßungsmail verschickt';
            }
        }

        return back()->with('status', $message.'.');
    }

    public function import(Request $request, Fanclub $fanclub): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', Rule::in(['append', 'replace'])],
            'file' => ['nullable', 'required_without:text', 'file', 'max:2048', 'mimes:csv,txt'],
            'text' => ['nullable', 'required_without:file', 'string', 'max:500000'],
            'welcome' => ['nullable', 'boolean'],
        ], [
            'file.required_without' => 'Bitte wähle eine Datei oder füge Namen ein.',
            'text.required_without' => 'Bitte wähle eine Datei oder füge Namen ein.',
        ], ['file' => 'Datei', 'text' => 'Namen']);

        $content = $request->hasFile('file')
            ? (string) file_get_contents($request->file('file')->getRealPath())
            : (string) $request->input('text');

        ['rows' => $rows, 'skipped' => $skipped, 'invalid_emails' => $invalidEmails] = MemberListImport::parse($content);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'Keine Namen gefunden. Erwartet wird je Zeile „Vorname;Nachname;E-Mail“.']);
        }
        if (count($rows) > MemberListImport::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Höchstens '.MemberListImport::MAX_ROWS.' Namen je Import.']);
        }

        $replace = $request->input('mode') === 'replace';

        // Lock: the member check of running reviews should not see a half-imported list.
        $result = BookingLock::run($fanclub->id, fn () => $this->importRows($fanclub, $rows, $replace));

        $activated = $this->activate->forEmails($result['emails']);
        $welcomed = $request->boolean('welcome') ? $this->welcome->handle($result['emails']) : 0;

        Audit::log('member_list.imported', null, [
            'mode' => $replace ? 'replace' : 'append',
            'added' => $result['added'], 'emails_added' => $result['emails_added'], 'duplicates' => $result['duplicates'],
            'skipped' => $skipped, 'invalid_emails' => $invalidEmails, 'removed' => $result['removed'], 'activated' => $activated,
        ]);

        $parts = ["{$result['added']} Namen importiert"];
        if ($result['emails_added'] > 0) {
            $parts[] = "{$result['emails_added']} E-Mail-Adressen bei vorhandenen Namen ergänzt";
        }
        if ($result['removed'] > 0) {
            $parts[] = "{$result['removed']} bisherige ersetzt";
        }
        if ($result['duplicates'] > 0) {
            $parts[] = "{$result['duplicates']} schon vorhanden";
        }
        if ($skipped > 0) {
            $parts[] = "{$skipped} Zeilen ohne Vor- und Nachname übersprungen";
        }
        if ($invalidEmails > 0) {
            $parts[] = "{$invalidEmails} ungültige E-Mail-Adressen weggelassen";
        }
        if ($activated > 0) {
            $parts[] = "{$activated} bestehende Konten als Mitglied freigeschaltet";
        }
        if ($welcomed > 0) {
            $parts[] = "{$welcomed} Begrüßungsmails verschickt";
        }

        return back()->with('status', implode(', ', $parts).'.');
    }

    public function welcome(SendMemberWelcomeMails $welcome): RedirectResponse
    {
        $sent = $welcome->handle();

        return back()->with('status', $sent > 0
            ? "{$sent} Begrüßungsmails verschickt."
            : 'Keine offenen Begrüßungsmails: Alle Adressen wurden schon begrüßt oder nutzen die Plattform bereits.');
    }

    public function destroy(Fanclub $fanclub, MemberListEntry $entry): RedirectResponse
    {
        Audit::log('member_list.removed', null, array_filter(['name' => $entry->fullName(), 'email' => $entry->email]));
        $entry->delete();

        return back()->with('status', "„{$entry->fullName()}“ entfernt.");
    }

    /**
     * @param  list<array{first_name: string, last_name: string, email: string|null}>  $rows
     * @return array{added: int, emails_added: int, duplicates: int, removed: int, emails: list<string>}
     */
    private function importRows(Fanclub $fanclub, array $rows, bool $replace): array
    {
        // Replacing the list must not welcome the same people again.
        $welcomedAt = $replace
            ? MemberListEntry::query()->whereNotNull('email')->whereNotNull('welcomed_at')->pluck('welcomed_at', 'email')->all()
            : [];
        $removed = $replace ? MemberListEntry::query()->delete() : 0;

        $byKey = MemberListEntry::query()->get(['id', 'name_key', 'email'])->keyBy('name_key');
        $usedEmails = $byKey->pluck('email')->filter()->flip()->all();
        $new = [];
        $emails = [];
        $emailsAdded = 0;
        $duplicates = 0;
        $now = now();

        foreach ($rows as $row) {
            $key = MemberMatcher::key($row['first_name'], $row['last_name']);
            $email = $row['email'];
            if ($email !== null && isset($usedEmails[$email])) {
                $email = null; // same address twice: keep it with the first name only
            }

            if (isset($byKey[$key])) {
                $existing = $byKey[$key];
                if ($email !== null && $existing->email === null) {
                    MemberListEntry::query()->whereKey($existing->id)->update(['email' => $email, 'updated_at' => $now]);
                    $existing->email = $email;
                    $usedEmails[$email] = true;
                    $emails[] = $email;
                    $emailsAdded++;
                } else {
                    $duplicates++;
                }

                continue;
            }

            if ($email !== null) {
                $usedEmails[$email] = true;
                $emails[] = $email;
            }
            $byKey[$key] = new MemberListEntry(['email' => $email]);
            // Bulk insert bypasses model events: set tenant and key explicitly.
            $new[] = [
                'first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'email' => $email,
                'fanclub_id' => $fanclub->id, 'name_key' => $key,
                'welcomed_at' => $email !== null ? ($welcomedAt[$email] ?? null) : null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        foreach (array_chunk($new, 500) as $chunk) {
            MemberListEntry::query()->insert($chunk);
        }

        return ['added' => count($new), 'emails_added' => $emailsAdded, 'duplicates' => $duplicates, 'removed' => $removed, 'emails' => $emails];
    }
}
