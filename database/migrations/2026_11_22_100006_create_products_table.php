<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money and quantities are integers in thousandths: 1 € = 1000, 6 ml = 6000.
     * package_cost is the full cost of one package, e.g. 6000 for 6 € (6 ml of content).
     * The cost per unit is package_cost * 1000 / content_quantity, so it is derived, not stored here.
     * Stock level is not stored: it is the sum of the product's stock movements.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('unit', ['g', 'ml', 'unit']);
            $table->bigInteger('content_quantity');
            $table->bigInteger('package_cost');
            $table->bigInteger('minimum_quantity')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
