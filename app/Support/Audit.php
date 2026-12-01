<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Tenancy\CurrentFanclub;
use Illuminate\Database\Eloquent\Model;

final class Audit
{
    /**
     * Record an admin action. The fanclub defaults to the current request's fanclub.
     *
     * @param  array<string, mixed>  $data
     */
    public static function log(string $action, ?Model $subject = null, array $data = [], ?Fanclub $fanclub = null): AuditLog
    {
        return AuditLog::create([
            'fanclub_id' => $fanclub?->getKey() ?? app(CurrentFanclub::class)->id(),
            'user_id' => auth()->id(),
            // actions during a support session are marked as such
            'support_session_id' => app(SupportAccess::class)->current()?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'data' => $data === [] ? null : $data,
        ]);
    }
}
