<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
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
 * Official member list of the fanclub (names only) for the automatic member check of orders.
 */
class MemberListController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $entries = MemberListEntry::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('first_name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('last_name', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.member-list', [
            'entries' => $entries,
            'total' => MemberListEntry::query()->count(),
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
        ], [], ['first_name' => 'Vorname', 'last_name' => 'Nachname']);

        $key = MemberMatcher::key($data['first_name'], $data['last_name']);
        if (MemberListEntry::query()->where('name_key', $key)->exists()) {
            throw ValidationException::withMessages(['first_name' => 'Dieser Name steht schon auf der Liste.']);
        }

        $entry = MemberListEntry::create($data);
        Audit::log('member_list.added', $entry, ['name' => $entry->fullName()]);

        return back()->with('status', "„{$entry->fullName()}“ hinzugefügt.");
    }

    public function import(Request $request, Fanclub $fanclub): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', Rule::in(['append', 'replace'])],
            'file' => ['nullable', 'required_without:text', 'file', 'max:2048', 'mimes:csv,txt'],
            'text' => ['nullable', 'required_without:file', 'string', 'max:500000'],
        ], [
            'file.required_without' => 'Bitte wähle eine Datei oder füge Namen ein.',
            'text.required_without' => 'Bitte wähle eine Datei oder füge Namen ein.',
        ], ['file' => 'Datei', 'text' => 'Namen']);

        $content = $request->hasFile('file')
            ? (string) file_get_contents($request->file('file')->getRealPath())
            : (string) $request->input('text');

        ['rows' => $rows, 'skipped' => $skipped] = MemberListImport::parse($content);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'Keine Namen gefunden. Erwartet wird je Zeile „Vorname;Nachname“.']);
        }
        if (count($rows) > MemberListImport::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Höchstens '.MemberListImport::MAX_ROWS.' Namen je Import.']);
        }

        $replace = $request->input('mode') === 'replace';

        // Lock: the member check of running reviews should not see a half-imported list.
        [$added, $duplicates, $removed] = BookingLock::run($fanclub->id, function () use ($fanclub, $rows, $replace): array {
            $removed = $replace ? MemberListEntry::query()->delete() : 0;

            $known = MemberListEntry::query()->pluck('name_key')->flip()->all();
            $new = [];
            $duplicates = 0;
            $now = now();

            foreach ($rows as $row) {
                $key = MemberMatcher::key($row['first_name'], $row['last_name']);
                if (isset($known[$key])) {
                    $duplicates++;

                    continue;
                }
                $known[$key] = true;
                // Bulk insert bypasses model events: set tenant and key explicitly.
                $new[] = [...$row, 'fanclub_id' => $fanclub->id, 'name_key' => $key, 'created_at' => $now, 'updated_at' => $now];
            }

            foreach (array_chunk($new, 500) as $chunk) {
                MemberListEntry::query()->insert($chunk);
            }

            return [count($new), $duplicates, $removed];
        });

        Audit::log('member_list.imported', null, [
            'mode' => $replace ? 'replace' : 'append',
            'added' => $added, 'duplicates' => $duplicates, 'skipped' => $skipped, 'removed' => $removed,
        ]);

        $message = "{$added} Namen importiert";
        if ($removed > 0) {
            $message .= ", {$removed} bisherige ersetzt";
        }
        if ($duplicates > 0) {
            $message .= ", {$duplicates} schon vorhanden";
        }
        if ($skipped > 0) {
            $message .= ", {$skipped} Zeilen ohne Vor- und Nachname übersprungen";
        }

        return back()->with('status', $message.'.');
    }

    public function destroy(Fanclub $fanclub, MemberListEntry $entry): RedirectResponse
    {
        Audit::log('member_list.removed', null, ['name' => $entry->fullName()]);
        $entry->delete();

        return back()->with('status', "„{$entry->fullName()}“ entfernt.");
    }
}
