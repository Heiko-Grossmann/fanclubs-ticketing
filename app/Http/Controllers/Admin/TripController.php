<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SaveTrip;
use App\Enums\BookingPhase;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TripRequest;
use App\Models\Fanclub;
use App\Models\Trip;
use App\Support\Audit;
use App\Support\LaunchSlots;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fanclub admin: create and edit trips, release them for non-members.
 * {trip} of another fanclub resolves to 404 (tenant-scoped route model binding).
 */
class TripController extends Controller
{
    public function index(): View
    {
        $upcoming = Trip::query()->with('categories')
            ->whereDate('match_date', '>=', today())
            ->orderBy('match_date')->orderBy('kickoff_time')
            ->get();

        $past = Trip::query()->with('categories')
            ->whereDate('match_date', '<', today())
            ->orderByDesc('match_date')
            ->limit(20)
            ->get();

        return view('admin.trips.index', ['upcoming' => $upcoming, 'past' => $past]);
    }

    public function create(Fanclub $fanclub): View
    {
        // Carry over bus data and meeting point from the latest trip; they rarely change.
        $latest = Trip::query()->latest('id')->first();

        $trip = new Trip([
            'bus_seats' => $latest?->bus_seats,
            'bus_price_cents' => $latest?->bus_price_cents,
            'non_member_surcharge_cents' => $fanclub->nonMemberSurchargeCents(),
            'meeting_point' => $latest?->meeting_point,
        ]);

        $categories = array_map(fn (array $c) => [
            'id' => null,
            'name' => $c['name'],
            'quantity' => $c['quantity'],
            'price' => $c['price'],
        ], $fanclub->defaultTripCategories());

        return view('admin.trips.form', [
            'trip' => $trip,
            'categories' => $categories,
            'schedule' => $fanclub->defaultTripScheduleFormState(),
        ]);
    }

    public function store(TripRequest $request, Fanclub $fanclub, SaveTrip $saveTrip): RedirectResponse
    {
        $attributes = $request->tripAttributes();
        $trip = LaunchSlots::reserve($fanclub, null, $attributes, fn () => $saveTrip->handle(null, $attributes, $request->categoryRows()));

        return redirect()->route('fanclub.admin.trips.index')
            ->with('status', "Fahrt „{$trip->opponent}“ angelegt".($trip->status === TripStatus::Draft ? ' (Entwurf, für Mitglieder unsichtbar).' : ' und veröffentlicht.'));
    }

    public function edit(Fanclub $fanclub, Trip $trip): View
    {
        $categories = $trip->categories->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'quantity' => $c->quantity,
            'price' => Money::toInput($c->price_cents),
        ])->all();

        return view('admin.trips.form', [
            'trip' => $trip,
            'categories' => $categories,
            'schedule' => $trip->scheduleFormState(),
        ]);
    }

    public function update(TripRequest $request, Fanclub $fanclub, Trip $trip, SaveTrip $saveTrip): RedirectResponse
    {
        $attributes = $request->tripAttributes();
        $moved = LaunchSlots::movesWithMatch($trip, $attributes);
        LaunchSlots::reserve($fanclub, $trip, $attributes, fn () => $saveTrip->handle($trip, $attributes, $request->categoryRows()));

        // A postponed match is always saved; a full window is only a hint then.
        $full = $moved && $trip->status === TripStatus::Published && $trip->booking_from->isFuture()
            ? LaunchSlots::fullMessage($fanclub, $trip->booking_from) : null;

        return redirect()->route('fanclub.admin.trips.edit', ['trip' => $trip])
            ->with('status', "Fahrt „{$trip->opponent}“ gespeichert.")
            ->with('warning', $full === null ? null : "Der Buchungsstart hat sich mit dem Spieldatum verschoben. {$full} Bitte verschiebe den Buchungsstart, wenn möglich.");
    }

    /**
     * Full windows of a day for the booking start, loaded by the trip form when the date changes. No names, no numbers.
     */
    public function fullStartTimes(Request $request, Fanclub $fanclub): JsonResponse
    {
        $data = $request->validate(['datum' => ['required', 'date_format:Y-m-d'], 'fahrt' => ['nullable', 'integer']]);
        $trip = isset($data['fahrt']) ? Trip::query()->find($data['fahrt']) : null;

        return response()->json(['full' => LaunchSlots::fullTimes($fanclub, CarbonImmutable::parse($data['datum']), $trip)]);
    }

    /**
     * Only drafts can be deleted; published trips may already have bookings (step 4).
     */
    public function destroy(Fanclub $fanclub, Trip $trip): RedirectResponse
    {
        if ($trip->status !== TripStatus::Draft) {
            throw ValidationException::withMessages(['trip' => 'Nur Entwürfe können gelöscht werden.']);
        }

        Audit::log('trip.deleted', $trip, ['opponent' => $trip->opponent, 'match_date' => $trip->match_date->toDateString()]);
        $trip->delete();

        return redirect()->route('fanclub.admin.trips.index')->with('status', "Entwurf „{$trip->opponent}“ gelöscht.");
    }

    /**
     * Manual switch: remaining seats become bookable for non-members now.
     */
    public function openForNonMembers(Fanclub $fanclub, Trip $trip): RedirectResponse
    {
        if ($trip->phase() !== BookingPhase::Members) {
            throw ValidationException::withMessages(['trip' => 'Die Freigabe für Nichtmitglieder ist nur während der Mitgliederphase möglich.']);
        }

        $trip->update(['opened_for_non_members_at' => now()]);
        Audit::log('trip.opened_for_non_members', $trip);

        return back()->with('status', "„{$trip->opponent}“ ist jetzt auch für Nichtmitglieder buchbar.");
    }
}
