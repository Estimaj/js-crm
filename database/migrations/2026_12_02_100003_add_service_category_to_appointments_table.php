<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every Appointment keeps the Service category it was booked with. The column
     * is filled from the Appointment's Service before it becomes required, so the
     * Appointments that already exist keep the category their Service had then.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('service_category_id')->nullable()->constrained('service_categories');
        });

        DB::table('appointments')->update([
            'service_category_id' => DB::raw(
                '(select services.service_category_id from services where services.id = appointments.service_id)'
            ),
        ]);

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('service_category_id')->change();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_category_id');
        });
    }
};
