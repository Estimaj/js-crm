<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * price, duration_minutes and hourly_rate are copied from the service and settings when the appointment
     * is created, so later changes do not alter history or reports.
     * Overlapping appointments are allowed, so there is no time-range constraint here.
     * A Visit is simply a Completed appointment.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->enum('status', ['pending', 'confirmed', 'completed', 'cancelled', 'no_show'])->default('pending');
            $table->bigInteger('price'); // thousandths
            $table->unsignedSmallInteger('duration_minutes');
            $table->bigInteger('hourly_rate'); // thousandths
            $table->text('colour_formula')->nullable();
            $table->text('notes')->nullable();
            $table->text('result')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('starts_at');
            $table->index(['user_id', 'starts_at']);
            $table->index(['client_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
