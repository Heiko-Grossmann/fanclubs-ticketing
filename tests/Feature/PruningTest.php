<?php

use App\Models\Fanclub;
use App\Models\LoginCode;
use App\Models\Membership;
use App\Models\User;

it('deletes rejected registrations after 30 days, including accounts without other purpose', function () {
    $a = Fanclub::factory()->create();
    $b = Fanclub::factory()->create();

    $oldRejected = member($a, 'rejected');
    $recentRejected = member($a, 'rejected');
    $rejectedButMemberElsewhere = member($a, 'rejected');
    Membership::factory()->for($b)->for($rejectedButMemberElsewhere)->create();

    Membership::acrossFanclubs()->whereIn('user_id', [$oldRejected->id, $rejectedButMemberElsewhere->id])
        ->update(['rejected_at' => now()->subDays(31)]);

    $this->artisan('model:prune', ['--model' => [Membership::class]])->assertSuccessful();

    expect(User::find($oldRejected->id))->toBeNull()
        ->and(User::find($recentRejected->id))->not->toBeNull()
        ->and(User::find($rejectedButMemberElsewhere->id))->not->toBeNull()
        ->and(Membership::acrossFanclubs()->where('user_id', $rejectedButMemberElsewhere->id)->count())->toBe(1);
});

it('deletes login codes after 90 days', function () {
    LoginCode::create(['email' => 'a@example.test', 'code_hash' => str_repeat('a', 64), 'expires_at' => now()]);
    $this->travel(91)->days();
    LoginCode::create(['email' => 'b@example.test', 'code_hash' => str_repeat('b', 64), 'expires_at' => now()]);

    $this->artisan('model:prune', ['--model' => [LoginCode::class]])->assertSuccessful();

    expect(LoginCode::pluck('email')->all())->toBe(['b@example.test']);
});
