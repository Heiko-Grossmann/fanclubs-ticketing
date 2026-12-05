<?php

namespace App\Http\Controllers;

use App\Mail\SupportRequestMail;
use App\Models\User;
use App\Support\AccountRoles;
use App\Tenancy\CurrentFanclub;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * Support form for signed-in users (menu → Support). Sends a mail to platform.support_email with the sender,
 * the fanclub of the current page and the sender's roles there; nothing is stored. Rate-limited per account.
 */
class SupportRequestController extends Controller
{
    public function __construct(private readonly CurrentFanclub $current) {}

    public function create(): View
    {
        abort_unless(self::enabled(), 404);

        return view('support.create');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
        ], [], ['subject' => 'Betreff', 'message' => 'Nachricht']);

        /** @var User $user */
        $user = $request->user();
        $fanclub = $this->current->get();

        Mail::to(config('platform.support_email'))->send(new SupportRequestMail(
            senderName: $user->full_name,
            senderEmail: $user->email,
            fanclubName: $fanclub?->name,
            fanclubSlug: $fanclub?->slug,
            roles: implode(' · ', AccountRoles::forArea($user, $fanclub)),
            subjectLine: $data['subject'],
            body: $data['message'],
            sentAt: now()->format('d.m.Y, H:i').' Uhr',
        ));

        return back()->with('status', 'Danke, deine Anfrage ist verschickt. Wir antworten an '.$user->email.'.');
    }

    public static function enabled(): bool
    {
        return filled(config('platform.support_email'));
    }
}
