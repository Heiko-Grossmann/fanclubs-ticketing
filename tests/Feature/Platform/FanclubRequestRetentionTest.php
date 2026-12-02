<?php

use App\Enums\FanclubStatus;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\User;

it('deletes unanswered fanclub requests after 90 days and frees the address', function () {
    $old = Fanclub::factory()->create(['status' => FanclubStatus::Requested, 'slug' => 'nordkurve', 'contact_email' => 'anna@example.test']);
    $young = Fanclub::factory()->create(['status' => FanclubStatus::Requested]);
    $activeOld = Fanclub::factory()->create(['status' => FanclubStatus::Active]);
    $suspendedOld = Fanclub::factory()->create(['status' => FanclubStatus::Suspended]);
    Fanclub::query()->whereKey([$old->id, $activeOld->id, $suspendedOld->id])
        ->update(['created_at' => now()->subDays(Fanclub::REQUEST_RETENTION_DAYS + 1)]);
    Fanclub::query()->whereKey($young->id)->update(['created_at' => now()->subDays(Fanclub::REQUEST_RETENTION_DAYS - 1)]);

    $this->artisan('model:prune', ['--model' => [Fanclub::class]])->assertSuccessful();

    expect(Fanclub::find($old->id))->toBeNull()
        ->and(Fanclub::find($young->id))->not->toBeNull()
        ->and(Fanclub::find($activeOld->id))->not->toBeNull()
        ->and(Fanclub::find($suspendedOld->id))->not->toBeNull();

    $log = AuditLog::where('action', 'fanclub.request_expired')->sole();
    expect($log->data)->toBe(['name' => $old->name, 'slug' => 'nordkurve']);

    // the address can be requested again
    $this->post('/fanclub-anfragen', [
        'name' => 'Nordkurve e.V.', 'slug' => 'nordkurve',
        'contact_first_name' => 'Ben', 'contact_last_name' => 'Kurz', 'contact_email' => 'ben@example.test',
    ])->assertSessionHasNoErrors();
});

it('tells the platform admin when an open request will be deleted', function () {
    $request = Fanclub::factory()->create(['status' => FanclubStatus::Requested]);
    $admin = User::factory()->platformAdmin()->withTwoFactor()->create();

    actingWithTwoFactor($admin)->get('/plattform')
        ->assertOk()
        ->assertSee('wird ohne Bearbeitung am '.$request->created_at->addDays(Fanclub::REQUEST_RETENTION_DAYS)->format('d.m.Y').' gelöscht');
});
