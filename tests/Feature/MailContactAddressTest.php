<?php

use App\Mail\BankAccountChangedMail;
use App\Mail\FanclubRequestRejectedMail;
use App\Mail\LoginCodeMail;
use App\Mail\SupportRequestMail;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Sends a mail through a fresh array mailer and returns the message as it would go out. */
function sentEmail(Mailable $mail): Email
{
    config(['mail.default' => 'array']);
    Mail::purge('array');
    Mail::to('petra@example.test')->sendNow($mail);

    return Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
}

function replyToAddresses(Email $email): array
{
    return array_map(fn (Address $a) => $a->getAddress(), $email->getReplyTo());
}

function useSupportAddress(?string $address): void
{
    config(['platform.support_email' => $address, 'mail.reply_to.address' => $address]);
}

it('sends replies to the support mailbox and says so', function () {
    useSupportAddress('support@example.test');

    $email = sentEmail(new LoginCodeMail(code: '123456', contextName: 'Fanclub Test', ttlMinutes: 10));

    expect(replyToAddresses($email))->toBe(['support@example.test'])
        ->and($email->getHtmlBody())->toContain('Antworten gehen an den Support der Plattform')->not->toContain('werden nicht gelesen');
});

it('sets no reply address without a support mailbox', function () {
    useSupportAddress(null);

    $email = sentEmail(new LoginCodeMail(code: '123456', contextName: 'Fanclub Test', ttlMinutes: 10));

    expect($email->getReplyTo())->toBe([])
        ->and($email->getHtmlBody())->toContain('werden nicht gelesen');
});

it('sends replies to a support request only to the person who asked', function () {
    useSupportAddress('support@example.test');

    $email = sentEmail(new SupportRequestMail(
        senderName: 'Petra Wolf', senderEmail: 'petra.wolf@example.test', fanclubName: null, fanclubSlug: null,
        roles: '', subjectLine: 'Frage', body: 'Text', sentAt: '15.12.2026, 12:00 Uhr',
    ));

    expect(replyToAddresses($email))->toBe(['petra.wolf@example.test'])
        ->and($email->getHtmlBody())->toContain('direkt an den Absender der Anfrage')->not->toContain('Antworten gehen an den Support');
});

it('names the platform addresses in mails and the privacy policy, the imprint keeps the company address', function () {
    useSupportAddress('support@example.test');
    $contact = config('legal.contact_email');

    $rejected = sentEmail(new FanclubRequestRejectedMail(fanclubName: 'Fanclub Test', firstName: 'Petra', reason: null));
    expect($rejected->getHtmlBody())->toContain($contact)
        ->and($rejected->getTextBody())->toContain($contact);

    $bank = sentEmail(new BankAccountChangedMail(
        fanclubName: 'Fanclub Test', oldAccount: null, newAccount: null, changedBy: 'Petra', changedAt: '15.12.2026, 12:00',
        settingsUrl: 'https://example.test',
    ));
    expect($bank->getHtmlBody())->toContain('support@example.test')
        ->and($bank->getTextBody())->toContain('support@example.test');

    $this->get('/datenschutz')->assertOk()->assertSee($contact);
    $this->get('/impressum')->assertOk()->assertSee(config('legal.operator.email'))->assertDontSee($contact);
});
