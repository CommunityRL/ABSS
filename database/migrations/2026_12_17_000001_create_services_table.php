<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            // Integer euro cents: no floating-point rounding on money (SDD 7.4).
            $table->unsignedInteger('price_cents');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // BR-01 as a last line of defence; form validation gives the user-facing message.
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_duration_check
            CHECK (duration_minutes BETWEEN 15 AND 240 AND duration_minutes % 15 = 0)');

        // Employee capability assignment (FR-05). Composite PK = the required unique pair.
        Schema::create('employee_services', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['employee_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_services');
        Schema::dropIfExists('services');
    }
};
