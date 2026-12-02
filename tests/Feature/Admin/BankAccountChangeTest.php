<?php

use App\Enums\MembershipRole;
use App\Mail\BankAccountChangedMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use App\Support\Iban;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create([
        'contact_email' => 'vorstand@example.test',
        'settings' => [
            'bank' => ['holder' => 'Fanclub Alt e.V.', 'iban' => 'DE89370400440532013000', 'bic' => null],
            'legal' => ['name' => 'Fanclub e.V.', 'address' => 'Hauptstr. 1', 'email' => 'kontakt@example.test', 'privacy_contact' => ''],
        ],
    ]);
    $this->admin = fanclubAdmin($this->fanclub);
    $this->url = "/{$this->fanclub->slug}/admin/einstellungen";
});

function bankPayload(array $overrides = []): array
{
    return [
        'categories' => [['name' => 'Stehplatz']],
        'bank_holder' => 'Fanclub Neu e.V.',
        'bank_iban' => 'DE02120300000000202051',
        'payment_days_before_match' => '3',
        ...$overrides,
    ];
}

it('masks IBANs', function () {
    expect(Iban::mask('DE89370400440532013000'))->toBe('DE89 •••• •••• •••• ••30 00');
});

it('mails all admins, including the one who changed it, and the contact addresses', function () {
    $second = fanclubAdmin($this->fanclub);
    $formerAdmin = fanclubAdmin($this->fanclub);
    Membership::acrossFanclubs()->where('user_id', $formerAdmin->id)->update(['status' => 'blocked']);
    member($this->fanclub);

    actingWithTwoFactor($this->admin)->put($this->url, bankPayload())
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'an 4 Adressen gemeldet') && ! str_contains($s, 'zweiten Admin'));

    Mail::assertQueuedCount(4);
    foreach ([$this->admin->email, $second->email, 'vorstand@example.test', 'kontakt@example.test'] as $email) {
        Mail::assertQueued(BankAccountChangedMail::class, fn ($m) => $m->hasTo($email));
    }
    Mail::assertNotQueued(BankAccountChangedMail::class, fn ($m) => $m->hasTo($formerAdmin->email));

    Mail::assertQueued(BankAccountChangedMail::class, function ($m) {
        $text = $m->render();

        return $m->oldAccount === 'Fanclub Alt e.V., IBAN DE89 •••• •••• •••• ••30 00'
            && $m->newAccount === 'Fanclub Neu e.V., IBAN DE02 •••• •••• •••• ••20 51'
            && $m->changedBy === $this->admin->full_name
            && ! str_contains($text, '0532013000') && str_contains($text, 'Warst du das nicht');
    });
});

it('keeps only masked IBANs in the change log', function () {
    actingWithTwoFactor($this->admin)->put($this->url, bankPayload())->assertSessionHasNoErrors();

    $log = AuditLog::where('action', 'settings.updated')->sole();

    expect($log->data['bank']['from']['iban'])->toBe('DE89 •••• •••• •••• ••30 00')
        ->and($log->data['bank']['to']['iban'])->toBe('DE02 •••• •••• •••• ••20 51')
        ->and($log->data['bank']['to']['holder'])->toBe('Fanclub Neu e.V.')
        ->and(json_encode($log->data))->not->toContain('0532013000');
});

it('sends nothing when the bank account stays the same', function () {
    actingWithTwoFactor($this->admin)->put($this->url, bankPayload([
        'bank_holder' => 'Fanclub Alt e.V.', 'bank_iban' => 'DE89 3704 0044 0532 0130 00', 'payment_days_before_match' => '5',
    ]))->assertSessionHasNoErrors();

    Mail::assertNothingQueued();
});

it('recommends a second admin when there is only one', function () {
    actingWithTwoFactor($this->admin)->get($this->url)->assertSee('Du bist der einzige Admin');

    actingWithTwoFactor($this->admin)->put($this->url, bankPayload())
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'Trag einen zweiten Admin ein'));
});

it('does not let platform staff change the bank account in a support session', function () {
    $supporter = User::factory()->platformSupport()->withTwoFactor()->create();
    $test = actingWithTwoFactor($supporter);
    $test->post('/plattform/support/sitzungen', ['fanclub_id' => $this->fanclub->id, 'reason' => 'Frage zur Zahlungsaufforderung'])
        ->assertSessionHasNoErrors();

    $test->get($this->url)->assertOk()->assertSee('Die Bankverbindung ist nur lesbar');
    $test->put($this->url, bankPayload())->assertSessionHasErrors('bank_iban');

    expect($this->fanclub->fresh()->bankAccount()['iban'])->toBe('DE89370400440532013000');
    Mail::assertNothingQueued();

    // other settings can still be saved in the session (bank unchanged)
    $test->put($this->url, bankPayload(['bank_holder' => 'Fanclub Alt e.V.', 'bank_iban' => 'DE89370400440532013000', 'payment_days_before_match' => '4']))
        ->assertSessionHasNoErrors();
    expect($this->fanclub->fresh()->paymentDaysBeforeMatch())->toBe(4);
});

it('treats the admin role check independently of other fanclubs', function () {
    $other = Fanclub::factory()->create();
    $foreignAdmin = fanclubAdmin($other);

    actingWithTwoFactor($this->admin)->put($this->url, bankPayload())->assertSessionHasNoErrors();

    Mail::assertNotQueued(BankAccountChangedMail::class, fn ($m) => $m->hasTo($foreignAdmin->email));
    expect(Membership::acrossFanclubs()->where('role', MembershipRole::Admin)->count())->toBe(2);
});
