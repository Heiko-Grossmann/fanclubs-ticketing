<?php

use App\Mail\FanclubRequestRejectedMail;
use App\Mail\LoginCodeMail;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

/**
 * Every mail has an HTML and a plain text part. Plain text alone gets rewritten to HTML by Brevo
 * (with a tracking pixel at the top), which looked broken and landed in spam.
 */
it('gives every mail an HTML and a plain text part', function () {
    $files = collect(File::files(app_path('Mail')))
        ->filter(fn ($file) => is_subclass_of('App\\Mail\\'.$file->getFilenameWithoutExtension(), Mailable::class));

    expect($files)->not->toBeEmpty();

    // Read the view names from the source: content() may need constructor data.
    foreach ($files as $file) {
        $source = File::get($file->getPathname());

        expect(preg_match("/view: '(mail\\.html\\.[a-z-]+)'/", $source, $html))->toBe(1, "{$file->getFilename()} has no HTML view")
            ->and(preg_match("/text: '(mail\\.[a-z-]+)'/", $source, $text))->toBe(1, "{$file->getFilename()} has no text view")
            ->and(view()->exists($html[1]))->toBeTrue("{$html[1]} missing")
            ->and(view()->exists($text[1]))->toBeTrue("{$text[1]} missing");
    }
});

it('sends mails as multipart with HTML and text, without external images', function () {
    config(['mail.default' => 'array']);

    Mail::to('petra@example.test')->send(new LoginCodeMail(code: '123456', contextName: 'Fanclub Test', ttlMinutes: 10));

    $email = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($email->getHtmlBody())->toContain('123456')->toContain('Impressum')->not->toContain('<img')
        ->and($email->getTextBody())->toContain('123456')->not->toContain('<p');
});

it('escapes user input in the HTML part', function () {
    $html = (new FanclubRequestRejectedMail(
        fanclubName: 'Fanclub <b>Fett</b>',
        firstName: 'Petra',
        reason: '<script>alert(1)</script>',
    ))->render();

    expect($html)->not->toContain('<script>')->not->toContain('<b>Fett</b>')
        ->toContain('&lt;script&gt;')->toContain('Fanclub &lt;b&gt;Fett&lt;/b&gt;');
});
