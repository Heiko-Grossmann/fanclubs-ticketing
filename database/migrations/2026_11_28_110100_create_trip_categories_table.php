<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('price_cents'); // ticket price without bus
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['trip_id', 'name']);
            $table->index(['fanclub_id', 'trip_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_categories');
    }
};
