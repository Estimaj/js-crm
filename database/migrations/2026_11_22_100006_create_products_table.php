<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * package_cost is the full cost of one package, e.g. 6.000 for 6 ml.
     * The cost per unit is package_cost / content_quantity, so it is derived, not stored here.
     * Stock level is not stored: it is the sum of the product's stock movements.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('unit', ['g', 'ml', 'unit']);
            $table->decimal('content_quantity', 12, 3);
            $table->decimal('package_cost', 12, 3);
            $table->decimal('minimum_quantity', 12, 3)->default(0);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
