<?php

use App\Mail\SupportRequestMail;
use App\Models\Fanclub;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['platform.support_email' => 'support@example.test']);
    $this->fanclub = Fanclub::factory()->create(['name' => 'Nordkurve Süd']);
    $this->admin = fanclubAdmin($this->fanclub, treasurer: true);
    $this->member = member($this->fanclub);
});

it('shows the menu with personal pages and role-based links', function () {
    actingWithTwoFactor($this->admin)->get("/{$this->fanclub->slug}")->assertOk()
        ->assertSee('Menü')
        ->assertSeeInOrder(['Über mich', 'Admin-Bereich', 'Kasse', 'Hilfe', 'Support', 'Abmelden']);

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}")->assertOk()
        ->assertSeeInOrder(['Über mich', 'Hilfe', 'Support', 'Abmelden'])
        ->assertDontSee("/{$this->fanclub->slug}/admin\"", false)
        ->assertDontSee("/{$this->fanclub->slug}/kasse\"", false);
});

it('hides the support entry without a recipient', function () {
    config(['platform.support_email' => null]);

    $this->actingAs($this->member)->get("/{$this->fanclub->slug}")->assertDontSee("/{$this->fanclub->slug}/support\"", false);
    $this->actingAs($this->member)->get("/{$this->fanclub->slug}/support")->assertNotFound();
});

it('shows the help page to guests with a help link in the header', function () {
    $this->get("/{$this->fanclub->slug}/anmelden")->assertSee("/{$this->fanclub->slug}/hilfe", false);

    $this->get("/{$this->fanclub->slug}/hilfe")->assertOk()
        ->assertSee('Anmelden')
        ->assertSee('Für Mitglieder')
        ->assertSee('Für Nichtmitglieder')
        ->assertSee('Für Kassenwarte')
        ->assertSee('Für Fanclub-Admins');
    $this->get('/hilfe')->assertOk();
});

it('opens the help sections matching the roles', function () {
    $open = fn ($response) => collect(['login', 'member', 'non-member', 'treasurer', 'admin'])
        ->filter(fn ($id) => str_contains($response->getContent(), "id=\"{$id}\" open"))->values()->all();

    expect($open($this->get("/{$this->fanclub->slug}/hilfe")))->toBe(['login'])
        ->and($open($this->actingAs($this->member)->get("/{$this->fanclub->slug}/hilfe")))->toBe(['member'])
        ->and($open($this->actingAs($this->admin)->get("/{$this->fanclub->slug}/hilfe")))->toBe(['member', 'treasurer', 'admin']);
});

it('sends a support request with sender, fanclub and role, reply to the sender', function () {
    $this->actingAs($this->member)->from("/{$this->fanclub->slug}/support")
        ->post("/{$this->fanclub->slug}/support", ['subject' => 'Code kommt nicht an', 'message' => "Hallo,\nkein Code."])
        ->assertRedirect("/{$this->fanclub->slug}/support")
        ->assertSessionHas('status');

    Mail::assertQueued(SupportRequestMail::class, function (SupportRequestMail $mail) {
        return $mail->hasTo('support@example.test')
            && $mail->hasReplyTo($this->member->email)
            && $mail->fanclubName === 'Nordkurve Süd'
            && $mail->roles === 'Mitglied'
            && $mail->subjectLine === 'Code kommt nicht an';
    });
});

it('requires login, subject and message for support requests and limits them', function () {
    $this->post("/{$this->fanclub->slug}/support", ['subject' => 'x', 'message' => 'y'])->assertRedirect();
    $this->get('/support')->assertRedirect();

    $this->actingAs($this->member)->post('/support', [])->assertSessionHasErrors(['subject', 'message']);

    // The invalid attempt above counts too: 5 per hour in total.
    foreach (range(1, 4) as $i) {
        $this->actingAs($this->member)->post('/support', ['subject' => "Frage {$i}", 'message' => 'Text']);
    }
    $this->actingAs($this->member)->post('/support', ['subject' => 'Frage 6', 'message' => 'Text'])->assertTooManyRequests();
    Mail::assertQueuedCount(4);
});

it('shows platform links in the menu for platform staff', function () {
    $platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();

    actingWithTwoFactor($platformAdmin)->get('/plattform')->assertOk()
        ->assertSeeInOrder(['Über mich', 'Plattform', 'Support-Sitzungen', 'Hilfe', 'Support', 'Abmelden']);
});
