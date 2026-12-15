<?php

return [
    /*
    | Sizes of a fanclub's tariff (maximum number of accesses, members and non-members); "individuell" allows any number.
    | Plans: App\Enums\FanclubPlan. New fanclubs start with the demo and the smallest size.
    */
    'plan_sizes' => [200, 500, 2000],

    /*
    | Support sessions (platform staff in a fanclub's admin area) end automatically after this time.
    */
    'support_session_minutes' => (int) env('SUPPORT_SESSION_MINUTES', 120),

    /*
    | Recipient of the support form (menu → Support) and default Reply-To of all mails (config/mail.php).
    | Empty: the form and the menu entry are hidden, mails have no Reply-To.
    */
    'support_email' => env('SUPPORT_EMAIL'),

    /*
    | Booking start of the members: maximum number of members per 30-minute window, all fanclubs together
    | (App\Support\LaunchSlots). 0 = no limit. To be adjusted after the load test (docs/performance.md).
    */
    'launch_slot_capacity' => (int) env('LAUNCH_SLOT_CAPACITY', 2000),

    /*
    | Limits for login code mails (abuse protection, not plan limits). "Known" = an account exists or the address
    | is on the fanclub's member list; members at a booking start are never affected by the caps for new addresses.
    | New addresses beyond the hourly caps get no mail (same response, warning in the log), so the caps reveal nothing.
    */
    'login_codes' => [
        'per_email_10_minutes' => (int) env('LOGIN_CODES_PER_EMAIL_10_MINUTES', 3),
        'per_email_day' => (int) env('LOGIN_CODES_PER_EMAIL_DAY', 10),
        'per_ip_hour' => (int) env('LOGIN_CODES_PER_IP_HOUR', 60),
        'new_addresses_hour_per_ip' => (int) env('LOGIN_CODES_NEW_PER_IP_HOUR', 5),
        'new_addresses_hour_per_fanclub' => (int) env('LOGIN_CODES_NEW_PER_FANCLUB_HOUR', 30),
        'new_addresses_hour_total' => (int) env('LOGIN_CODES_NEW_TOTAL_HOUR', 100),
        // Seconds per SMTP reply. Codes are sent within the request; if the mail provider stalls, the page must not wait
        // for PHP's default (60 s). Worst case is twice this value, because the mailer still waits for the reply to QUIT.
        'mail_timeout' => (int) env('LOGIN_CODES_MAIL_TIMEOUT', 5),
    ],

    /*
    | Database dumps taken by deploy/deploy.sh before each migration (full copies incl. personal data).
    | app:apply-retention deletes them after this many days, so they never outlive the anonymization period
    | when deploys are rare. Default path: <DEPLOY_PATH>/shared/backups (base_path() is releases/<name>);
    | locally the directory does not exist and nothing happens.
    */
    'deploy_backups' => [
        'path' => env('DEPLOY_BACKUP_PATH', dirname(base_path(), 2).'/shared/backups'),
        'days' => (int) env('DEPLOY_BACKUP_DAYS', 30),
    ],
];
