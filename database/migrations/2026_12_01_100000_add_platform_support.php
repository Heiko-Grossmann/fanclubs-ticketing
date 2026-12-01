<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Support users (granted by platform admins) and time-limited support sessions
     * that give platform staff access to a fanclub's admin area.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_support')->default(false)->after('is_platform_admin');
        });

        Schema::create('support_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();
            // kept when the support user is deleted (traceability for the fanclub)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 255);
            $table->dateTime('started_at');
            $table->dateTime('expires_at');
            $table->dateTime('ended_at')->nullable();

            $table->index(['fanclub_id', 'started_at']);
            $table->index(['user_id', 'ended_at']);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('support_session_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('support_session_id');
        });

        Schema::dropIfExists('support_sessions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_platform_support');
        });
    }
};
