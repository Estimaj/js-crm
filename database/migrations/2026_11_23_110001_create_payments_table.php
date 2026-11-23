<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per amount received towards an appointment (ADR 0004), so an
     * appointment can be paid in parts or by several methods.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount'); // thousandths
            $table->enum('method', ['cash', 'card', 'bank_transfer', 'other']);
            $table->date('received_on');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index('received_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
