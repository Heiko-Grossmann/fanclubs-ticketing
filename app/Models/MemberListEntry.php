<?php

namespace App\Models;

use App\Support\MemberMatcher;
use App\Tenancy\BelongsToFanclub;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One person of the fanclub's official member list: first and last name, optionally e-mail.
 *
 * Names are used for the member check of ticket holders. A listed e-mail address
 * is activated as fanclub member on its first login (no approval needed).
 */
#[Fillable(['fanclub_id', 'first_name', 'last_name', 'email', 'welcomed_at'])]
class MemberListEntry extends Model
{
    use BelongsToFanclub;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'welcomed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MemberListEntry $entry): void {
            $entry->first_name = MemberMatcher::clean($entry->first_name);
            $entry->last_name = MemberMatcher::clean($entry->last_name);
            $entry->name_key = MemberMatcher::key($entry->first_name, $entry->last_name);
            $entry->email = filled($entry->email) ? User::normalizeEmail($entry->email) : null;
        });
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
