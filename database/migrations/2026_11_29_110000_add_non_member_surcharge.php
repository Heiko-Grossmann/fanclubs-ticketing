<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extra charge on the bus trip for non-members (per ticket and bus-only seat).
        Schema::table('trips', function (Blueprint $table) {
            $table->unsignedInteger('non_member_surcharge_cents')->default(0)->after('bus_price_cents');
        });

        // Snapshot of the surcharge contained in price_cents.
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('surcharge_cents')->default(0)->after('price_cents');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('surcharge_cents');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('non_member_surcharge_cents');
        });
    }
};
