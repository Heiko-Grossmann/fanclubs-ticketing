<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fanclubs', function (Blueprint $table) {
            // Fanclub-specific defaults, e.g. default ticket categories for new trips
            $table->json('settings')->nullable()->after('branding');
        });
    }

    public function down(): void
    {
        Schema::table('fanclubs', function (Blueprint $table) {
            $table->dropColumn('settings');
        });
    }
};
