<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        /*
        | The server's own Postfix via the Plesk sendmail wrapper (-t: recipients from the headers,
        | Symfony adds -f with the sender). Fallback when the mail provider fails; no DKIM, SPF covers the
        | server IP through the "a" mechanism of fanclub-ticketing.de.
        */
        'server' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SERVER_SENDMAIL_PATH', '/usr/sbin/sendmail -t -i'),
        ],

        /*
        | MAIL_MAILER=fallback: tries the mailers in order (App\Mail\Transport\FallbackTransport); one that
        | fails is skipped for retry_after seconds by all processes. Later e.g. "smtp,ses,server".
        */
        'fallback' => [
            'transport' => 'fallback',
            'mailers' => array_values(array_filter(array_map('trim', explode(',', (string) env('MAIL_FALLBACK_MAILERS', 'smtp,server'))))),
            'retry_after' => (int) env('MAIL_FALLBACK_RETRY_AFTER', 120),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

    /*
    | Default Reply-To of all mails: the support mailbox, because nobody reads the sender noreply@.
    | Without SUPPORT_EMAIL there is no Reply-To. Mails with their own Reply-To must replace it, see SupportRequestMail.
    */
    'reply_to' => [
        'address' => env('SUPPORT_EMAIL'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')).' Support',
    ],

    /*
    | Recipient allowlist (staging): comma-separated domains, e.g. "cuadrum.de,gmx.de".
    | Mails with any other recipient are not sent (App\Listeners\RestrictMailRecipients).
    | Empty = no restriction (local with MAIL_MAILER=log, production).
    */
    'allowed_recipient_domains' => array_values(array_filter(array_map(
        fn (string $domain) => strtolower(trim($domain)),
        explode(',', (string) env('MAIL_ALLOWED_DOMAINS', '')),
    ))),

];
