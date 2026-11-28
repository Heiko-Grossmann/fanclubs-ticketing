<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            // Ticket data of this trip was anonymized (deletion concept, default 3 months after the match).
            $table->dateTime('anonymized_at')->nullable()->after('opened_for_non_members_at');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('anonymized_at');
        });
    }
};
