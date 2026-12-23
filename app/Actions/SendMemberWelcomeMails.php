<?php

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Mail\MemberWelcomeMail;
use App\Models\MemberListEntry;
use App\Models\Membership;
use App\Support\Audit;
use App\Tenancy\CurrentFanclub;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Welcome mail to listed addresses that were not welcomed yet. Each address gets it once;
 * addresses that already use the platform (active account in this fanclub) are skipped.
 */
class SendMemberWelcomeMails
{
    public function __construct(private readonly CurrentFanclub $current) {}

    /**
     * @param  list<string>|null  $emails  only these addresses (e.g. just imported); null = all not welcomed yet
     * @return int number of mails queued
     */
    public function handle(?array $emails = null): int
    {
        $fanclub = $this->current->require();
        $entries = $this->recipients($emails);

        $sent = 0;
        $fanclubUrl = route('fanclub.home', ['fanclub' => $fanclub->slug]);
        $privacyUrl = route('fanclub.privacy', ['fanclub' => $fanclub->slug]);

        foreach ($entries as $entry) {
            Mail::mailer($this->mailer())->to($entry->email)->queue(new MemberWelcomeMail(
                fanclubName: $fanclub->name,
                firstName: $entry->first_name,
                fanclubUrl: $fanclubUrl,
                privacyUrl: $privacyUrl,
            ));
            $entry->forceFill(['welcomed_at' => now()])->save();
            $sent++;
        }

        if ($sent > 0) {
            Audit::log('member_list.welcomed', null, ['count' => $sent]);
        }

        return $sent;
    }

    /**
     * The recipients did not ask for this mail, so it must not go through the fallback provider (Amazon SES).
     */
    private function mailer(): ?string
    {
        return config('mail.default') === 'fallback' ? config('mail.mailers.fallback.unrequested') : null;
    }

    /**
     * Listed addresses that would get the welcome mail now.
     *
     * @param  list<string>|null  $emails
     * @return Collection<int, MemberListEntry>
     */
    public function recipients(?array $emails = null): Collection
    {
        $entries = MemberListEntry::query()
            ->whereNotNull('email')
            ->whereNull('welcomed_at')
            ->when($emails !== null, fn ($q) => $q->whereIn('email', $emails))
            ->orderBy('id')
            ->get();

        if ($entries->isEmpty()) {
            return $entries;
        }

        $active = Membership::query()
            ->where('status', MembershipStatus::Active)
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->whereIn('users.email', $entries->pluck('email'))
            ->pluck('users.email')
            ->flip();

        return $entries->reject(fn (MemberListEntry $e) => isset($active[$e->email]))->values();
    }
}
