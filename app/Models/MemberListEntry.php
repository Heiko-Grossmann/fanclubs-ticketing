<?php

namespace App\Models;

use App\Support\MemberMatcher;
use App\Tenancy\BelongsToFanclub;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One name of the fanclub's official member list (first and last name only).
 */
#[Fillable(['fanclub_id', 'first_name', 'last_name'])]
class MemberListEntry extends Model
{
    use BelongsToFanclub;

    protected static function booted(): void
    {
        static::saving(function (MemberListEntry $entry): void {
            $entry->first_name = MemberMatcher::clean($entry->first_name);
            $entry->last_name = MemberMatcher::clean($entry->last_name);
            $entry->name_key = MemberMatcher::key($entry->first_name, $entry->last_name);
        });
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
