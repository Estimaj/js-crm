<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An append-only ledger: rows are never updated or deleted.
     * quantity is signed: positive increases stock, negative decreases it.
     * A reversal points at the movement it cancels through reverses_movement_id.
     * unit_cost and total_cost are copied when the movement is created.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['inbound', 'outbound', 'adjustment', 'reversal']);
            $table->bigInteger('quantity'); // thousandths, signed
            $table->bigInteger('unit_cost')->nullable(); // thousandths
            $table->bigInteger('total_cost')->nullable(); // thousandths
            $table->foreignId('purchase_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reverses_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['product_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
