<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A manual reminder of something owed to the authorities by a due date. The amount is
     * optional and in thousandths (ADR 0002). Obligations never count in any figure and are
     * hard-deleted.
     */
    public function up(): void
    {
        Schema::create('obligations', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['iva', 'social_security', 'irs', 'other']);
            $table->string('description');
            $table->date('due_date');
            $table->bigInteger('amount')->nullable(); // thousandths
            $table->enum('status', ['todo', 'done']);
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('obligations');
    }
};
