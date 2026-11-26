<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A cost the salon records by hand that is not a Purchase. Amounts are in
     * thousandths (ADR 0002). Expenses are hard-deleted, so there is no soft delete.
     */
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->bigInteger('amount'); // thousandths
            $table->date('date');
            $table->unsignedTinyInteger('vat_rate'); // 23 or 0
            $table->enum('kind', ['fixed', 'variable', 'other']);
            $table->enum('status', ['paid', 'pending']);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index('date');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
