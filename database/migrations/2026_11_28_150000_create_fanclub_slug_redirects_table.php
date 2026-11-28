<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Old addresses of renamed fanclubs keep working (redirect to the current slug).
        Schema::create('fanclub_slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 40)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fanclub_slug_redirects');
    }
};
