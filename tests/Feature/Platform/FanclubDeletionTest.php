<?php

use App\Enums\FanclubStatus;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Trip;
use App\Models\User;
use App\Tenancy\CurrentFanclub;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();

    $this->fanclub = Fanclub::factory()->create(['name' => 'Nordkurve Süd']);
    $this->other = Fanclub::factory()->create();

    $this->admin = fanclubAdmin($this->fanclub);
    $this->member = member($this->fanclub);
    $this->shared = member($this->fanclub);
    Membership::factory()->for($this->other)->for($this->shared)->create();
    $this->otherMember = member($this->other);

    $trips = collect([$this->fanclub, $this->other])->map(fn (Fanclub $club) => Trip::factory()->for($club)->inMemberPhase()
        ->withCategories([['Stehplatz', 5, 1800]])
        ->create(['bus_seats' => 10]));

    $this->actingAs($this->member)->post(bookingUrl($trips[0]), bookingPayload($trips[0]))->assertSessionHasNoErrors();
    $this->actingAs($this->otherMember)->post(bookingUrl($trips[1]), bookingPayload($trips[1]))->assertSessionHasNoErrors();
    app(CurrentFanclub::class)->set(null);

    DB::table('login_codes')->insert(['email' => $this->member->email, 'code_hash' => 'x', 'expires_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $this->member->id, 'payload' => '', 'last_activity' => time()]);

    actingWithTwoFactor($this->platformAdmin)
        ->patch("/plattform/fanclubs/{$this->fanclub->slug}/status", ['status' => 'suspended']);
});

/**
 * Rows per table that still reference the given fanclub (every table with a fanclub_id column).
 *
 * @return array<string, int>
 */
function rowsOfFanclub(int $fanclubId): array
{
    return collect(DB::select("SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'fanclub_id'"))
        ->mapWithKeys(fn ($row) => [$row->t => DB::table($row->t)->where('fanclub_id', $fanclubId)->count()])
        ->filter()
        ->all();
}

it('deletes a suspended fanclub with all its data', function () {
    $id = $this->fanclub->id;
    expect(rowsOfFanclub($id))->toHaveKeys(['trips', 'orders', 'order_items', 'memberships', 'audit_logs']);
    $otherBefore = rowsOfFanclub($this->other->id);

    actingWithTwoFactor($this->platformAdmin)
        ->delete("/plattform/fanclubs/{$this->fanclub->slug}/endgueltig", ['confirm_name' => 'Nordkurve Süd'])
        ->assertRedirect('/plattform')
        ->assertSessionHas('status', fn (string $s) => str_contains($s, '1 Fahrten, 1 Bestellungen, 3 Mitgliedschaften, 2 Konten'));

    expect(Fanclub::find($id))->toBeNull()
        ->and(rowsOfFanclub($id))->toBe([])
        ->and(rowsOfFanclub($this->other->id))->toBe($otherBefore);
});

it('deletes accounts without other memberships, keeps the rest', function () {
    actingWithTwoFactor($this->platformAdmin)
        ->delete("/plattform/fanclubs/{$this->fanclub->slug}/endgueltig", ['confirm_name' => 'Nordkurve Süd']);

    expect(User::find($this->admin->id))->toBeNull()
        ->and(User::find($this->member->id))->toBeNull()
        ->and(User::find($this->shared->id))->not->toBeNull()
        ->and(User::find($this->otherMember->id))->not->toBeNull()
        ->and(User::find($this->platformAdmin->id))->not->toBeNull()
        ->and(DB::table('login_codes')->where('email', $this->member->email)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $this->member->id)->exists())->toBeFalse();
});

it('leaves a platform audit entry without personal data', function () {
    actingWithTwoFactor($this->platformAdmin)
        ->delete("/plattform/fanclubs/{$this->fanclub->slug}/endgueltig", ['confirm_name' => 'Nordkurve Süd']);

    $log = AuditLog::where('action', 'platform.fanclub_deleted')->sole();

    expect($log->fanclub_id)->toBeNull()
        ->and($log->user_id)->toBe($this->platformAdmin->id)
        ->and($log->data)->toBe([
            'name' => 'Nordkurve Süd', 'slug' => $this->fanclub->slug,
            'trips' => 1, 'orders' => 1, 'memberships' => 3, 'users' => 2,
        ]);
});

it('requires the exact fanclub name', function () {
    actingWithTwoFactor($this->platformAdmin)
        ->from("/plattform/fanclubs/{$this->fanclub->slug}")
        ->delete("/plattform/fanclubs/{$this->fanclub->slug}/endgueltig", ['confirm_name' => 'nordkurve süd'])
        ->assertSessionHasErrors('confirm_name');

    expect(Fanclub::find($this->fanclub->id))->not->toBeNull();
});

it('deletes only suspended fanclubs', function () {
    actingWithTwoFactor($this->platformAdmin)->delete("/plattform/fanclubs/{$this->other->slug}/endgueltig", ['confirm_name' => $this->other->name])
        ->assertSessionHasErrors('confirm_name');

    expect($this->other->fresh()->status)->toBe(FanclubStatus::Active);
});

it('shows the delete form only for suspended fanclubs', function () {
    actingWithTwoFactor($this->platformAdmin)->get("/plattform/fanclubs/{$this->fanclub->slug}")
        ->assertSee('Fanclub endgültig löschen')
        ->assertSee('confirm_name', false);

    actingWithTwoFactor($this->platformAdmin)->get("/plattform/fanclubs/{$this->other->slug}")
        ->assertDontSee('Fanclub endgültig löschen')
        ->assertSee('Löschen ist nur bei gesperrten Fanclubs möglich');
});

it('is not available to fanclub admins', function () {
    actingWithTwoFactor($this->admin)
        ->delete("/plattform/fanclubs/{$this->fanclub->slug}/endgueltig", ['confirm_name' => 'Nordkurve Süd'])
        ->assertForbidden();

    expect(Fanclub::find($this->fanclub->id))->not->toBeNull();
});
