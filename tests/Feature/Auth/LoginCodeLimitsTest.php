<?php

use App\Mail\LoginCodeMail;
use App\Models\Fanclub;
use App\Models\MemberListEntry;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->loginUrl = "/{$this->fanclub->slug}/anmelden";
    $this->codeUrl = "/{$this->fanclub->slug}/anmelden/code";
});

function codesSentTo(string $email): int
{
    return Mail::sent(LoginCodeMail::class, fn (LoginCodeMail $m) => $m->hasTo($email))->count();
}

it('limits codes per address and day', function () {
    config(['platform.login_codes.per_email_10_minutes' => 100]);
    $member = member($this->fanclub);

    foreach (range(1, 10) as $i) {
        $this->post($this->loginUrl, ['email' => $member->email])->assertSessionHasNoErrors();
    }
    $this->post($this->loginUrl, ['email' => $member->email])->assertSessionHasErrors('email');

    expect(codesSentTo($member->email))->toBe(10);
});

it('caps codes to new addresses per fanclub silently, but never for members', function () {
    Log::spy();
    config(['platform.login_codes.new_addresses_hour_per_fanclub' => 2, 'platform.login_codes.new_addresses_hour_per_ip' => 100]);
    $member = member($this->fanclub);
    app(CurrentFanclub::class)->runAs($this->fanclub, fn () => MemberListEntry::create(['first_name' => 'Lisa', 'last_name' => 'Liste', 'email' => 'liste@example.test']));

    foreach (['neu1@example.test', 'neu2@example.test', 'neu3@example.test', 'neu4@example.test'] as $email) {
        // same response for every address, also beyond the cap
        $this->post($this->loginUrl, ['email' => $email])->assertRedirect($this->codeUrl)->assertSessionHasNoErrors();
    }

    expect(codesSentTo('neu1@example.test') + codesSentTo('neu2@example.test'))->toBe(2)
        ->and(codesSentTo('neu3@example.test') + codesSentTo('neu4@example.test'))->toBe(0);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message) => str_contains($message, 'capped'));

    // members and addresses on the member list still get their code
    $this->post($this->loginUrl, ['email' => $member->email])->assertSessionHasNoErrors();
    $this->post($this->loginUrl, ['email' => 'liste@example.test'])->assertSessionHasNoErrors();
    expect(codesSentTo($member->email))->toBe(1)->and(codesSentTo('liste@example.test'))->toBe(1);

    // the cap is per fanclub
    $other = Fanclub::factory()->create();
    $this->post("/{$other->slug}/anmelden", ['email' => 'neu5@example.test']);
    expect(codesSentTo('neu5@example.test'))->toBe(1);
});

it('caps codes to new addresses across all fanclubs', function () {
    config(['platform.login_codes.new_addresses_hour_total' => 2, 'platform.login_codes.new_addresses_hour_per_ip' => 100]);
    $other = Fanclub::factory()->create();

    $this->post($this->loginUrl, ['email' => 'a@example.test']);
    $this->post("/{$other->slug}/anmelden", ['email' => 'b@example.test']);
    $this->post("/{$other->slug}/anmelden", ['email' => 'c@example.test'])->assertSessionHasNoErrors();

    expect(codesSentTo('c@example.test'))->toBe(0);
    Mail::assertSentCount(2);
});

it('sends at most 5 codes per hour from one IP to new addresses, silently', function () {
    $member = member($this->fanclub);

    foreach (range(1, 6) as $i) {
        $this->post($this->loginUrl, ['email' => "neu{$i}@example.test"])->assertSessionHasNoErrors();
    }

    expect(codesSentTo('neu6@example.test'))->toBe(0);
    Mail::assertSentCount(5);

    $this->post($this->loginUrl, ['email' => $member->email])->assertSessionHasNoErrors();
    expect(codesSentTo($member->email))->toBe(1);
});

it('applies the visible IP limit to known and new addresses alike', function () {
    config(['platform.login_codes.per_ip_hour' => 3]);
    $member = member($this->fanclub);

    $this->post($this->loginUrl, ['email' => 'neu1@example.test'])->assertSessionHasNoErrors();
    $this->post($this->loginUrl, ['email' => 'neu2@example.test'])->assertSessionHasNoErrors();
    $this->post($this->loginUrl, ['email' => $member->email])->assertSessionHasNoErrors();

    $this->post($this->loginUrl, ['email' => $member->email])->assertSessionHasErrors('email');
    $this->post($this->loginUrl, ['email' => 'neu3@example.test'])->assertSessionHasErrors('email');
});
