<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            // Relative date rules, e.g. {"booking_from": {"days": 14, "time": "19:00"}}; see App\Support\TripSchedule
            $table->json('schedule')->nullable()->after('booking_until');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('schedule');
        });
    }
};
