<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            // restrictOnDelete: referenced users/services are deactivated, never deleted (BR-15, SDD 7.3).
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            // Half-open UTC interval [starts_at_utc, ends_at_utc) (BR-14, SDD 8.1).
            $table->dateTime('starts_at_utc');
            $table->dateTime('ends_at_utc');
            $table->string('status', 16)->default('confirmed');
            // Snapshots keep history correct after the catalog changes (FR-21).
            $table->string('service_name_snapshot', 120);
            $table->unsignedSmallInteger('duration_minutes_snapshot');
            $table->unsignedInteger('price_cents_snapshot');
            $table->string('customer_note', 500)->nullable();
            $table->dateTime('cancelled_at_utc')->nullable();
            $table->timestamps();

            // SDD 7.3. No UNIQUE(employee_id, starts_at_utc): it cannot stop partial
            // overlaps, so BR-07 is enforced by the locked conflict query (ALG-02).
            $table->index(['employee_id', 'starts_at_utc', 'ends_at_utc', 'status']);
            $table->index(['customer_id', 'starts_at_utc']);
            $table->index(['service_id', 'starts_at_utc']);
        });

        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_check
            CHECK (status IN ('confirmed', 'cancelled', 'completed', 'no_show'))");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_interval_check
            CHECK (starts_at_utc < ends_at_utc)');
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
