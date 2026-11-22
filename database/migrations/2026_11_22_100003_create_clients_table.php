<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Only the name is required. Nothing here is unique: two clients may share a name or a phone.
     * colour_formula is the client's current formula, updated when a Completed appointment changes it.
     */
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('nif', 20)->nullable();
            $table->date('birth_date')->nullable();
            $table->text('notes')->nullable();
            $table->text('colour_formula')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('name');
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
