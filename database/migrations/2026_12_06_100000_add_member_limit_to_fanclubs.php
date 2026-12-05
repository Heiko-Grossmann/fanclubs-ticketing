<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tariff = plan (fixed keys instead of free text) + size (maximum number of accesses).
 * Expand only: plan stays a string column; old free-text values are mapped, unknown ones cleared.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fanclubs', function (Blueprint $table) {
            $table->unsignedInteger('member_limit')->nullable()->after('plan');
        });

        DB::table('fanclubs')->where('plan', 'Testphase')->update(['plan' => 'demo']);
        DB::table('fanclubs')->where('plan', 'Basis')->update(['plan' => 'basic']);
        DB::table('fanclubs')->where('plan', 'Premium')->update(['plan' => 'premium']);
        DB::table('fanclubs')->whereNotNull('plan')->whereNotIn('plan', ['demo', 'basic', 'premium', 'free'])->update(['plan' => null]);
    }

    public function down(): void
    {
        Schema::table('fanclubs', function (Blueprint $table) {
            $table->dropColumn('member_limit');
        });
    }
};
