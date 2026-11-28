<?php

use App\Enums\MemberMatch;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Support\MemberListImport;
use App\Support\MemberMatcher;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->fanclub = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->url = "/{$this->fanclub->slug}/admin/mitgliederliste";
});

function listNames(Fanclub $fanclub): array
{
    return MemberListEntry::acrossFanclubs()->where('fanclub_id', $fanclub->id)
        ->orderBy('last_name')->orderBy('first_name')->get()
        ->map(fn ($e) => $e->fullName())->all();
}

it('imports an Excel CSV in Windows-1252 with header and extra columns', function () {
    $csv = mb_convert_encoding("Nr;Nachname;Vorname;Ort\r\n1;Müller;Thomas;München\r\n2;Weiß;Jörg;Köln\r\n3;;Ohne;Nachname\r\n", 'Windows-1252', 'UTF-8');
    $file = UploadedFile::fake()->createWithContent('mitglieder.csv', $csv);

    actingWithTwoFactor($this->admin)->post("{$this->url}/import", ['file' => $file, 'mode' => 'append'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, '2 Namen importiert') && str_contains($s, '1 Zeilen'));

    expect(listNames($this->fanclub))->toBe(['Thomas Müller', 'Jörg Weiß']);

    $log = AuditLog::where('action', 'member_list.imported')->sole();
    expect($log->data)->toMatchArray(['added' => 2, 'skipped' => 1]);
});

it('imports pasted names, skips duplicates and can replace the list', function () {
    actingWithTwoFactor($this->admin)->post("{$this->url}/import", ['text' => "Thomas Müller\nAnna Maria Schmidt\nthomas müller", 'mode' => 'append'])
        ->assertSessionHasNoErrors();
    expect(listNames($this->fanclub))->toBe(['Thomas Müller', 'Anna Maria Schmidt']);

    actingWithTwoFactor($this->admin)->post("{$this->url}/import", ['text' => "Vorname,Nachname\nErika,Mustermann", 'mode' => 'replace'])
        ->assertSessionHas('status', fn ($s) => str_contains($s, '2 bisherige ersetzt'));
    expect(listNames($this->fanclub))->toBe(['Erika Mustermann']);
});

it('rejects empty imports and lets admins add and remove single names', function () {
    actingWithTwoFactor($this->admin)->post("{$this->url}/import", ['text' => ";;\n", 'mode' => 'append'])->assertSessionHasErrors('file');

    actingWithTwoFactor($this->admin)->post($this->url, ['first_name' => ' Lena ', 'last_name' => 'Groß'])->assertSessionHasNoErrors();
    actingWithTwoFactor($this->admin)->post($this->url, ['first_name' => 'lena', 'last_name' => 'Gross'])->assertSessionHasErrors('first_name');

    $entry = MemberListEntry::acrossFanclubs()->sole();
    expect($entry->first_name)->toBe('Lena');

    actingWithTwoFactor($this->admin)->delete("{$this->url}/{$entry->id}")->assertSessionHasNoErrors();
    expect(MemberListEntry::acrossFanclubs()->count())->toBe(0);
});

it('keeps member lists separate per fanclub', function () {
    $other = Fanclub::factory()->create();
    $foreign = app(CurrentFanclub::class)->runAs($other, fn () => MemberListEntry::create(['first_name' => 'Fremd', 'last_name' => 'Name']));

    actingWithTwoFactor($this->admin)->get($this->url)->assertOk()->assertDontSee('Fremd');
    actingWithTwoFactor($this->admin)->delete("{$this->url}/{$foreign->id}")->assertNotFound();
    actingWithTwoFactor($this->admin)->post("{$this->url}/import", ['text' => 'Neu Name', 'mode' => 'replace']);

    expect(MemberListEntry::acrossFanclubs()->where('fanclub_id', $other->id)->count())->toBe(1);
});

it('is only reachable for fanclub admins', function () {
    $this->actingAs(member($this->fanclub))->get($this->url)->assertForbidden();
});

it('matches names exactly, similar or not at all', function (string $first, string $last, MemberMatch $expected) {
    $matcher = new MemberMatcher(collect([
        new MemberListEntry(['first_name' => 'Thomas', 'last_name' => 'Müller']),
        new MemberListEntry(['first_name' => 'Alexander', 'last_name' => 'Schmidt-Weber']),
        new MemberListEntry(['first_name' => 'José', 'last_name' => 'García']),
    ]));

    expect($matcher->match($first, $last)['result'])->toBe($expected);
})->with([
    'exact' => ['Thomas', 'Müller', MemberMatch::Exact],
    'umlaut spelled out, case' => ['thomas', 'MUELLER', MemberMatch::Exact],
    'hyphen and spaces' => ['Alexander', 'Schmidt Weber', MemberMatch::Exact],
    'accents' => ['Jose', 'Garcia', MemberMatch::Exact],
    'typo in first name' => ['Tomas', 'Müller', MemberMatch::Similar],
    'short first name' => ['Alex', 'Schmidt-Weber', MemberMatch::Similar],
    'typo in last name' => ['Thomas', 'Müler', MemberMatch::Similar],
    'swapped' => ['Müller', 'Thomas', MemberMatch::Similar],
    'other person' => ['Erika', 'Müller', MemberMatch::None],
    'unknown' => ['Max', 'Mustermann', MemberMatch::None],
]);

it('parses CSV variants', function () {
    $anna = ['first_name' => 'Anna', 'last_name' => 'Berg', 'email' => null];

    expect(MemberListImport::parse("Vorname\tNachname\nAnna\tBerg\n")['rows'])->toBe([$anna])
        ->and(MemberListImport::parse("\xEF\xBB\xBFAnna;Berg\r\nBen;\"Kurz, Lang\"")['rows'])->toBe([
            $anna,
            ['first_name' => 'Ben', 'last_name' => 'Kurz, Lang', 'email' => null],
        ])
        ->and(MemberListImport::parse('Nachname;Vorname'."\n".'Berg;Anna')['rows'])->toBe([$anna]);
});

it('parses e-mail addresses and drops invalid ones', function () {
    $parsed = MemberListImport::parse("Vorname;Nachname;Ort;E-Mail\nAnna;Berg;Köln; Anna.Berg@Example.TEST \nBen;Kurz;Bonn;keine-adresse\n");

    expect($parsed['rows'])->toBe([
        ['first_name' => 'Anna', 'last_name' => 'Berg', 'email' => 'anna.berg@example.test'],
        ['first_name' => 'Ben', 'last_name' => 'Kurz', 'email' => null],
    ])->and($parsed['invalid_emails'])->toBe(1)
        ->and(MemberListImport::parse("Anna;Berg;anna@example.test\nBen Kurz ben@example.test")['rows'])->toBe([
            ['first_name' => 'Anna', 'last_name' => 'Berg', 'email' => 'anna@example.test'],
        ])
        // header without e-mail column: other columns are not taken as address
        ->and(MemberListImport::parse("Vorname;Nachname;Ort\nAnna;Berg;x@y.de")['invalid_emails'])->toBe(0)
        ->and(MemberListImport::parse("Vorname;Nachname;Ort\nAnna;Berg;x@y.de")['rows'][0]['email'])->toBeNull();
});
