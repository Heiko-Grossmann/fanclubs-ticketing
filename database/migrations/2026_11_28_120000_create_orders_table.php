<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Order number = payment reference, e.g. "2026-0012" (unique per fanclub)
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('number', 20);

            // Optional contact for questions; confirmations go to the login e-mail
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 40)->nullable();

            $table->string('review_status', 20)->default('pending');
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();

            // Last confirmation that the ticket holders agreed to pass on their data
            $table->dateTime('consent_at');

            $table->timestamps();

            $table->unique(['trip_id', 'user_id']);
            $table->unique(['fanclub_id', 'year', 'sequence']);
            $table->unique(['fanclub_id', 'number']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete(); // denormalized for seat counting
            // SaveTrip refuses to delete categories with items; cascade only for fanclub/trip deletion.
            $table->foreignId('trip_category_id')->nullable()->constrained()->cascadeOnDelete();

            $table->string('type', 20);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email')->nullable(); // for the digital ticket; not needed for bus-only
            $table->boolean('is_member')->default(true);
            $table->unsignedInteger('price_cents'); // snapshot at booking time, incl. bus

            $table->string('status', 20);
            $table->string('status_before_return', 20)->nullable();
            $table->dateTime('email_changed_at')->nullable();
            $table->timestamps();

            $table->index(['trip_id', 'type', 'status']);
            $table->index(['trip_category_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
