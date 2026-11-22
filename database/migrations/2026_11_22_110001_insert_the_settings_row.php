<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The app keeps exactly one settings row, so create it here.
     */
    public function up(): void
    {
        if (DB::table('settings')->doesntExist()) {
            DB::table('settings')->insert([
                'hourly_rate' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->delete();
    }
};
