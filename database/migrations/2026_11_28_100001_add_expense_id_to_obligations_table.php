<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An Obligation holds an optional link to at most one Expense (its Despesa associada).
     * Deleting the Expense clears the link.
     */
    public function up(): void
    {
        Schema::table('obligations', function (Blueprint $table) {
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('obligations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
        });
    }
};
