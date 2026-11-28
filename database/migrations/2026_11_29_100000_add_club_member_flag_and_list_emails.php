<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Member of the fanclub (may book from the member phase) or guest account (only after release).
        Schema::table('memberships', function (Blueprint $table) {
            $table->boolean('is_club_member')->default(false)->after('advance_access');
        });

        // Optional e-mail: a listed address is activated as member on its first login.
        Schema::table('member_list_entries', function (Blueprint $table) {
            $table->string('email')->nullable()->after('last_name');
            $table->dateTime('welcomed_at')->nullable()->after('name_key');

            $table->unique(['fanclub_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::table('member_list_entries', function (Blueprint $table) {
            $table->dropUnique(['fanclub_id', 'email']);
            $table->dropColumn(['email', 'welcomed_at']);
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn('is_club_member');
        });
    }
};
