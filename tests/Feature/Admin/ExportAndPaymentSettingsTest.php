<?php

use App\Enums\OrderItemStatus;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\OrderItem;
use App\Models\Trip;
use App\Support\Csv;
use App\Support\GiroCode;
use App\Support\Iban;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->admin = fanclubAdmin($this->fanclub);
    $this->member = member($this->fanclub);
    $this->trip = Trip::factory()->for($this->fanclub)->inMemberPhase()
        ->withCategories([['Stehplatz', 5, 1800], ['Sitzplatz', 2, 4200]])
        ->create(['bus_seats' => 10, 'opponent' => 'FC Hafenstadt']);
    $this->base = "/{$this->fanclub->slug}/admin";
});

it('exports the club list with paid tickets only, or all seats, without formulas', function () {
    $this->actingAs($this->member)->post(bookingUrl($this->trip), bookingPayload($this->trip, [
        ['Stehplatz', 'Anna', 'Berg'], ['Sitzplatz', '=HYPERLINK("x")', 'Zorn'], ['Stehplatz', 'Ben', 'Abel'],
    ], [['Bea', 'Bus']]))->assertSessionHasNoErrors();

    $items = OrderItem::acrossFanclubs()->orderBy('id')->get();
    $items[0]->forceFill(['status' => OrderItemStatus::Paid])->save();
    $items[1]->forceFill(['status' => OrderItemStatus::Assigned])->save();

    $csv = actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/{$this->trip->id}/export/verein")
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    $lines = explode("\n", trim(substr($csv, 3)));
    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($lines[0])->toBe('Vorname;Nachname;E-Mail;Kategorie')
        ->and(count($lines))->toBe(3)
        ->and($lines[1])->toStartWith('Anna;Berg;')
        ->and($lines[2])->toStartWith('"\'=HYPERLINK(""x"")";Zorn;');

    $all = actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/{$this->trip->id}/export/verein?alle=1")->streamedContent();
    expect(count(explode("\n", trim($all))))->toBe(4); // header + 3 tickets, no bus-only

    $bus = actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/{$this->trip->id}/export/bus")->streamedContent();
    $busLines = explode("\n", trim(substr($bus, 3)));
    expect($busLines[0])->toBe('Nr;Nachname;Vorname;Platz;Bestellung;Status')
        ->and(count($busLines))->toBe(5)
        ->and($busLines[1])->toStartWith('1;Abel;Ben;Stehplatz;')
        ->and($bus)->toContain('Bus;Bea;"Nur Bus"');

    expect(AuditLog::where('action', 'trip.exported')->count())->toBe(3);
});

it('does not export trips of other fanclubs', function () {
    $other = Trip::factory()->for(Fanclub::factory()->create())->create();

    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/{$other->id}/export/bus")->assertNotFound();
    actingWithTwoFactor($this->admin)->get("{$this->base}/fahrten/{$this->trip->id}/export/sonstwas")->assertNotFound();
});

it('stores the bank account and payment deadline in the settings, logged', function () {
    actingWithTwoFactor($this->admin)->put("{$this->base}/einstellungen", [
        'categories' => [['name' => 'Stehplatz']],
        'bank_holder' => 'Fanclub Nordtribüne e.V.',
        'bank_iban' => 'de89 3704 0044 0532 0130 00',
        'bank_bic' => 'cobadeffxxx',
        'payment_days_before_match' => '5',
    ])->assertSessionHasNoErrors();

    $fanclub = $this->fanclub->fresh();
    expect($fanclub->bankAccount())->toBe(['holder' => 'Fanclub Nordtribüne e.V.', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX'])
        ->and($fanclub->paymentDaysBeforeMatch())->toBe(5);

    $log = AuditLog::where('action', 'settings.updated')->sole();
    expect($log->data)->toHaveKeys(['bank', 'payment_days_before_match']);
});

it('validates IBAN and BIC', function (array $input, string $field) {
    actingWithTwoFactor($this->admin)->put("{$this->base}/einstellungen", [
        'categories' => [['name' => 'Stehplatz']],
        'bank_holder' => 'Fanclub',
        'bank_iban' => 'DE89370400440532013000',
        'payment_days_before_match' => 3,
        ...$input,
    ])->assertSessionHasErrors($field);
})->with([
    'wrong checksum' => [['bank_iban' => 'DE89370400440532013001'], 'bank_iban'],
    'too short' => [['bank_iban' => 'DE8937040044053201'], 'bank_iban'],
    'bad BIC' => [['bank_bic' => 'XYZ'], 'bank_bic'],
    'IBAN without holder' => [['bank_holder' => ''], 'bank_holder'],
    'too many days' => [['payment_days_before_match' => 90], 'payment_days_before_match'],
]);

it('builds the EPC payload of the GiroCode', function () {
    $code = new GiroCode('Fanclub Nordtribüne e.V.', 'DE89 3704 0044 0532 0130 00', 'COBADEFFXXX', 13500, '2026-0012');

    expect($code->payload())->toBe("BCD\n002\n1\nSCT\nCOBADEFFXXX\nFanclub Nordtribüne e.V.\nDE89370400440532013000\nEUR135.00\n\n\n2026-0012")
        ->and(substr($code->png(), 1, 3))->toBe('PNG')
        ->and($code->svg())->toContain('<svg');
});

it('checks IBANs and escapes CSV cells', function () {
    expect(Iban::isValid('GB82 WEST 1234 5698 7654 32'))->toBeTrue()
        ->and(Iban::isValid('DE00370400440532013000'))->toBeFalse()
        ->and(Iban::format('DE89370400440532013000'))->toBe('DE89 3704 0044 0532 0130 00')
        ->and(Csv::cell('+49 170'))->toBe("'+49 170")
        ->and(Csv::cell('Anna'))->toBe('Anna');
});
