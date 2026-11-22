<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The units and total are typed in at confirmation, so they stay null while the purchase is under review.
     * All values are integers in thousandths (1 € = 1000).
     * unit_cost = total_paid * 1000 / units_received, rounded to a whole thousandth.
     */
    public function up(): void
    {
        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->bigInteger('units_received')->nullable();
            $table->bigInteger('total_paid')->nullable();
            $table->bigInteger('unit_cost')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_lines');
    }
};
