<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fanclubs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 40)->unique();
            $table->string('status', 20)->default('requested')->index();

            // Contact from the access request (becomes the first fanclub admin)
            $table->string('contact_first_name', 100)->nullable();
            $table->string('contact_last_name', 100)->nullable();
            $table->string('contact_email')->nullable();
            $table->text('request_message')->nullable();

            // Design variables per fanclub (colors, logo, terms)
            $table->json('branding')->nullable();

            // Billing (invoicing is manual for now)
            $table->string('plan', 50)->nullable();
            $table->date('contract_ends_at')->nullable();
            $table->unsignedInteger('tickets_sold_count')->default(0);

            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fanclubs');
    }
};
