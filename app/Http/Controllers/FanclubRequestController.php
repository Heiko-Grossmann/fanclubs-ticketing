<?php

namespace App\Http\Controllers;

use App\Enums\FanclubStatus;
use App\Mail\FanclubRequestedMail;
use App\Models\Fanclub;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * Public form: a fanclub asks the platform admin for access.
 */
class FanclubRequestController extends Controller
{
    public function create(): View
    {
        return view('fanclub-request.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => Fanclub::slugRules(),
            'contact_first_name' => ['required', 'string', 'max:100'],
            'contact_last_name' => ['required', 'string', 'max:100'],
            'contact_email' => ['required', 'string', 'email', 'max:255'],
            'request_message' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'name' => 'Name des Fanclubs', 'slug' => 'Wunschadresse',
            'contact_first_name' => 'Vorname', 'contact_last_name' => 'Nachname',
            'contact_email' => 'E-Mail-Adresse', 'request_message' => 'Nachricht',
        ]);

        $fanclub = Fanclub::create([
            ...$data,
            'contact_email' => User::normalizeEmail($data['contact_email']),
            'status' => FanclubStatus::Requested,
        ]);

        $platformAdmins = User::where('is_platform_admin', true)->pluck('email');
        foreach ($platformAdmins as $email) {
            Mail::to($email)->queue(new FanclubRequestedMail(
                fanclubName: $fanclub->name,
                contactName: trim($fanclub->contact_first_name.' '.$fanclub->contact_last_name),
                platformUrl: route('platform.index'),
            ));
        }

        // The form view shows only this confirmation instead of an empty form.
        return redirect()->route('fanclub-request.create')
            ->with('fanclub_requested', ['name' => $fanclub->name, 'email' => $fanclub->contact_email]);
    }
}
