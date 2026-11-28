<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();

            // Match
            $table->string('opponent', 100);
            $table->string('venue', 10)->default('away');
            $table->date('match_date');
            $table->time('kickoff_time')->nullable(); // often fixed only weeks before the match
            $table->string('meeting_point')->nullable();

            $table->string('status', 20)->default('draft');
            $table->string('allocation_mode', 20)->default('quota');
            $table->boolean('waitlist_enabled')->default(false);

            // Bus: every ticket includes a bus seat; remaining seats are sold as "bus only"
            $table->string('bus_mode', 20)->default('bus_required');
            $table->unsignedSmallInteger('bus_seats');
            $table->unsignedInteger('bus_price_cents');

            // Booking dates (local time, Europe/Berlin)
            $table->dateTime('advance_booking_from')->nullable();
            $table->unsignedTinyInteger('advance_limit')->default(1);
            $table->dateTime('booking_from');
            $table->dateTime('members_only_until')->nullable();
            $table->dateTime('opened_for_non_members_at')->nullable();
            $table->dateTime('booking_until');

            $table->timestamps();

            $table->index(['fanclub_id', 'match_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
