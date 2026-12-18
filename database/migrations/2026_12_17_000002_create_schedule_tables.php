<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employee working time. Times are Europe/Riga wall-clock values (BR-14), not UTC.
 * Overlap between intervals of one employee cannot be expressed as a CHECK; it is
 * enforced in application code under the employee-row lock (ALG-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO-8601: 1 = Monday .. 7 = Sunday
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
            $table->index(['employee_id', 'weekday']);
        });

        // BR-12: inside 06:00-22:00, start before end (so no overnight intervals).
        DB::statement("ALTER TABLE weekly_availabilities ADD CONSTRAINT weekly_availabilities_bounds_check
            CHECK (weekday BETWEEN 1 AND 7 AND start_time >= '06:00:00' AND end_time <= '22:00:00' AND start_time < end_time)");

        Schema::create('availability_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
            $table->date('exception_date');
            // A full day off is stored as 06:00-22:00 (SDD 7.2).
            $table->time('start_time');
            $table->time('end_time');
            $table->string('reason', 160)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'exception_date']);
        });

        DB::statement("ALTER TABLE availability_exceptions ADD CONSTRAINT availability_exceptions_bounds_check
            CHECK (start_time >= '06:00:00' AND end_time <= '22:00:00' AND start_time < end_time)");
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_exceptions');
        Schema::dropIfExists('weekly_availabilities');
    }
};
