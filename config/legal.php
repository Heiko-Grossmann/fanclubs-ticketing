<?php

/*
| Operator of the platform (imprint, privacy policy). Public company data, see
| https://www.cuadrum.de/de/impressum/ – keep both in sync.
*/
return [
    'operator' => [
        'name' => 'CUADRUM GmbH',
        'street' => 'Simonsgasse 7',
        'city' => '96489 Niederfüllbach',
        'country' => 'Deutschland',
        'managing_director' => 'Heiko Großmann',
        'phone' => '+49 9565 34930-30',
        'email' => 'info@cuadrum.de',
        'register_court' => 'Amtsgericht Coburg',
        'register_number' => 'HRB 5396',
        'vat_id' => 'DE 267730414',
    ],

    /*
    | Contact address of the platform (privacy policy, mails); the imprint keeps the company address above.
    | Shared mailbox in Microsoft 365, like support@ (platform.support_email).
    */
    'contact_email' => 'info@fanclub-ticketing.de',

    /*
    | Hosting provider named in the privacy policy (processor, data centre in Germany).
    */
    'hoster' => env('LEGAL_HOSTER', 'webspace-verkauf.de (vServer, Standort Deutschland)'),

    /*
    | Mail delivery: named in the privacy policy once decided (EU provider or own Postfix).
    */
    'mail_provider' => env('LEGAL_MAIL_PROVIDER'),

    /*
    | Second mail provider (Amazon SES), used only while the first one fails (MAIL_MAILER=fallback). The privacy
    | policy names it and its US parent company only when set.
    */
    'mail_fallback_provider' => env('LEGAL_MAIL_FALLBACK_PROVIDER'),

    /*
    | Mailboxes of the platform team (support@, info@): receive support requests and replies to platform mails.
    | Transfers outside the EU are possible in exceptional cases, see the privacy policy and docs/recht/avv-vorlage.md.
    */
    'mailbox_provider' => 'Microsoft Ireland Operations Limited, Dublin, Irland (Microsoft 365)',

    /*
    | Supervisory authority for the operator (Bavaria, private sector).
    */
    'supervisory_authority' => 'Bayerisches Landesamt für Datenschutzaufsicht (BayLDA), Promenade 18, 91522 Ansbach, www.lda.bayern.de',

    /*
    | The privacy policy is a draft until it has been reviewed legally. Shows a notice while true.
    */
    'privacy_draft' => (bool) env('LEGAL_PRIVACY_DRAFT', true),

    'privacy_updated' => '22.12.2026',
];
