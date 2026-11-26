<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The VAT rate of a Purchase, 23 or 0. Existing Purchases get 23. */
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->unsignedTinyInteger('vat_rate')->default(23)->after('purchase_date');
        });

        DB::table('purchases')->update(['vat_rate' => 23]);
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('vat_rate');
        });
    }
};
