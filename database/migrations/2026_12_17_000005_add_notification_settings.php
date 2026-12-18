<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CR-07 (proposed): phone number and notification preference per user, and a marker so each
 * booking gets at most one reminder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 16)->nullable()->after('email'); // E.164, e.g. +37120000000
            $table->string('notify_via', 8)->default('email')->after('phone');
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_notify_via_check CHECK (notify_via IN ('email', 'sms', 'both'))");

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at_utc')->nullable()->after('cancelled_at_utc');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('reminder_sent_at_utc'));
        DB::statement('ALTER TABLE users DROP CHECK users_notify_via_check');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['phone', 'notify_via']));
    }
};
