<?php

use App\Mail\MembershipApprovedMail;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['mail.default' => 'array']);
});

function sendApproval(string $to): void
{
    Mail::to($to)->send(new MembershipApprovedMail('Test-Fanclub', 'https://example.test/anmelden'));
}

it('sends only to allowed domains when a list is configured', function () {
    config(['mail.allowed_recipient_domains' => ['cuadrum.de', 'gmx.de']]);
    Event::fake([MessageSent::class]);
    Log::spy();

    sendApproval('Tester+x@Cuadrum.de');
    sendApproval('someone@gmx.de');
    sendApproval('real.person@t-online.de');

    Event::assertDispatchedTimes(MessageSent::class, 2);
    Log::shouldHaveReceived('warning')->once()
        ->withArgs(fn ($message, $context) => $context['domains'] === ['t-online.de'] && ! str_contains(json_encode($context), 'real.person'));
});

it('does not restrict without a configured list', function () {
    config(['mail.allowed_recipient_domains' => []]);
    Event::fake([MessageSent::class]);

    sendApproval('real.person@t-online.de');

    Event::assertDispatchedTimes(MessageSent::class, 1);
});
