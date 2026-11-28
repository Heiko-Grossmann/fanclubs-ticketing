<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Official member list of the fanclub (names only) for the automatic member check.
        Schema::create('member_list_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('name_key', 210); // normalized "first last" for matching
            $table->timestamps();

            $table->index(['fanclub_id', 'name_key']);
        });

        // One payment request per sending; an order can get several (follow-up bookings).
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fanclub_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30); // payment reference: order number, "-2" etc. for follow-ups
            $table->unsignedInteger('amount_cents');
            $table->date('due_on');
            $table->dateTime('sent_at');
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['fanclub_id', 'reference']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('payment_request_id')->nullable()->after('status_before_return')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_request_id');
        });
        Schema::dropIfExists('payment_requests');
        Schema::dropIfExists('member_list_entries');
    }
};
