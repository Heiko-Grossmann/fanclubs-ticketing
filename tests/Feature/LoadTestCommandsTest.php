<?php

use App\Models\Fanclub;
use App\Models\Order;
use App\Models\Trip;
use App\Models\TripCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    // the CSV cookies point to database sessions, as on staging
    config(['session.driver' => 'database']);
    $this->csv = storage_path('framework/testing/loadtest-'.uniqid().'.csv');
});

afterEach(function () {
    File::delete($this->csv);
});

/** @return list<array<string, string>> */
function loadtestRows(string $path): array
{
    $lines = array_map(fn ($l) => str_getcsv($l, escape: ''), array_filter(explode("\n", File::get($path))));
    $header = array_shift($lines);

    return array_map(fn ($l) => array_combine($header, $l), $lines);
}

it('refuses to run in production', function (string $command) {
    app()['env'] = 'production';

    $this->artisan($command)->assertFailed();
    expect(Fanclub::where('slug', 'like', 'lasttest-%')->exists())->toBeFalse();
})->with(['app:loadtest-seed', 'app:loadtest-cleanup', 'app:loadtest-report']);

it('seeds fanclubs, members, a trip and usable sessions', function () {
    $this->artisan('app:loadtest-seed', ['--fanclubs' => 2, '--members' => 5, '--quota' => 10, '--start-in' => 0, '--output' => $this->csv])
        ->assertSuccessful();

    expect(Fanclub::where('slug', 'like', 'lasttest-%')->pluck('slug')->all())->toBe(['lasttest-1', 'lasttest-2'])
        ->and(User::where('email', 'like', 'lasttest-%')->count())->toBe(7) // 3 + 2 members, 2 admins
        ->and(Trip::acrossFanclubs()->count())->toBe(2);

    $rows = loadtestRows($this->csv);
    expect($rows)->toHaveCount(7)
        ->and(collect($rows)->where('role', 'admin'))->toHaveCount(2)
        ->and(substr(sprintf('%o', fileperms($this->csv)), -3))->toBe('600');

    // a member cookie from the CSV is a logged-in session: page, availability, booking
    $member = collect($rows)->firstWhere('role', 'member');
    $base = "/{$member['slug']}/fahrten/{$member['trip_id']}";
    $client = fn () => $this->withUnencryptedCookie($member['cookie_name'], $member['cookie']);

    $r = $client()->get($base);
    $page = $r->assertOk()->assertSee('Verbindlich bestellen');
    preg_match('/name="_token" value="([^"]+)"/', $page->getContent(), $m);

    $client()->getJson("{$base}/plaetze")->assertOk()->assertJson(['open' => true]);

    $category = explode('|', $member['category_ids'])[0];
    $client()->post("{$base}/buchen", [
        '_token' => $m[1],
        'tickets' => [['category_id' => $category, 'first_name' => 'Last', 'last_name' => 'Test', 'email' => 'ticket@example.test', 'is_member' => '1']],
        'consent' => '1',
    ])->assertRedirect("{$base}#bestellung")->assertSessionHasNoErrors();
    expect(Order::acrossFanclubs()->count())->toBe(1);

    // the admin cookie passes 2FA and opens the order overview (fresh guard, as in a new request)
    auth()->forgetGuards();
    $admin = collect($rows)->firstWhere('role', 'admin');
    $this->withUnencryptedCookie($admin['cookie_name'], $admin['cookie'])
        ->get("/{$admin['slug']}/admin/fahrten/{$admin['trip_id']}/bestellungen")->assertOk();

    $this->artisan('app:loadtest-report')->assertSuccessful()->expectsOutputToContain('Keine Überbuchung');
});

it('refuses a second seed but renews sessions on request', function () {
    $this->artisan('app:loadtest-seed', ['--fanclubs' => 1, '--members' => 2, '--output' => $this->csv])->assertSuccessful();
    $first = loadtestRows($this->csv)[0]['cookie'];

    $this->artisan('app:loadtest-seed', ['--fanclubs' => 1, '--members' => 2, '--output' => $this->csv])->assertFailed();

    $this->artisan('app:loadtest-seed', ['--sessions-only' => true, '--output' => $this->csv])->assertSuccessful();
    $rows = loadtestRows($this->csv);
    expect($rows)->toHaveCount(3)->and($rows[0]['cookie'])->not->toBe($first)
        ->and(DB::table('sessions')->count())->toBe(3);
});

it('reports overbooking', function () {
    $this->artisan('app:loadtest-seed', ['--fanclubs' => 1, '--members' => 1, '--quota' => 2, '--start-in' => 0, '--output' => $this->csv])->assertSuccessful();
    $trip = Trip::acrossFanclubs()->sole();
    $category = TripCategory::acrossFanclubs()->where('trip_id', $trip->id)->orderBy('id')->first();
    $orderId = DB::table('orders')->insertGetId([
        'fanclub_id' => $trip->fanclub_id, 'trip_id' => $trip->id, 'user_id' => User::where('email', 'like', 'lasttest-1-%')->value('id'),
        'year' => 2026, 'sequence' => 1, 'number' => '2026-0001', 'consent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ([1, 2] as $n) {
        DB::table('order_items')->insert([
            'fanclub_id' => $trip->fanclub_id, 'trip_id' => $trip->id, 'order_id' => $orderId, 'type' => 'ticket',
            'trip_category_id' => $category->id, 'status' => 'booked', 'first_name' => "A{$n}", 'last_name' => 'B',
            'price_cents' => 100, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $this->artisan('app:loadtest-report')->assertFailed()->expectsOutputToContain('Überbuchung festgestellt');
});

it('cleans up fanclubs, accounts, sessions and the CSV', function () {
    $other = Fanclub::factory()->create();
    $this->artisan('app:loadtest-seed', ['--fanclubs' => 2, '--members' => 4, '--output' => $this->csv])->assertSuccessful();

    $this->artisan('app:loadtest-cleanup', ['--output' => $this->csv])->assertSuccessful();

    expect(Fanclub::pluck('id')->all())->toBe([$other->id])
        ->and(User::where('email', 'like', 'lasttest-%')->exists())->toBeFalse()
        ->and(DB::table('sessions')->count())->toBe(0)
        ->and(File::exists($this->csv))->toBeFalse();
});
