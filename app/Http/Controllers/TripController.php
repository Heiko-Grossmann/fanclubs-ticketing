<?php

namespace App\Http\Controllers;

use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Member view of a trip: prices, booking phases and countdown.
 * Drafts and past trips are hidden from members; admins may preview them.
 */
class TripController extends Controller
{
    public function show(Request $request, Fanclub $fanclub, Trip $trip): View
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('membership');
        $isPreview = ! $trip->isVisibleToMembers();

        abort_if($isPreview && ! $membership->isActiveAdmin(), 404);

        $trip->load('categories');

        return view('trips.show', [
            'trip' => $trip,
            'membership' => $membership,
            'phase' => $trip->phase(),
            'opensAt' => $trip->bookingOpensFor($membership->advance_access),
            'isPreview' => $isPreview,
        ]);
    }
}
