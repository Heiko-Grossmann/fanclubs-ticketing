<?php

use App\Http\Middleware\RequireTwoFactor;
use App\Mail\LoginCodeMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against the Sail MariaDB "testing" database and are
| reset between tests via RefreshDatabase.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Active fanclub admin with confirmed 2FA.
 */
function fanclubAdmin(Fanclub $fanclub): User
{
    $user = User::factory()->withTwoFactor()->create();
    Membership::factory()->for($fanclub)->for($user)->admin()->create();

    return $user;
}

function member(Fanclub $fanclub, string $state = 'active'): User
{
    $user = User::factory()->create();
    $factory = Membership::factory()->for($fanclub)->for($user);
    ($state === 'active' ? $factory : $factory->{$state}())->create();

    return $user;
}

/**
 * Log in as the user and mark 2FA as passed for this session.
 */
function actingWithTwoFactor(User $user): TestCase
{
    return test()->actingAs($user)->withSession([RequireTwoFactor::SESSION_KEY => $user->getKey()]);
}

/**
 * Request a login code via HTTP (Mail must be faked) and return the code from the mail.
 */
function requestLoginCode(string $loginUrl, string $email): string
{
    test()->post($loginUrl, ['email' => $email]);

    $code = null;
    Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code, $email): bool {
        if ($mail->hasTo($email)) {
            $code = $mail->code;
        }

        return true;
    });

    return $code;
}
