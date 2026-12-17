<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The salon's Client hours: four times kept to the minute ("HH:MM") that
     * apply to every operating day, and a flag per weekday. The defaults are the
     * salon's current hours, so existing and fresh installs both start with them.
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('opening_time', 5)->default('09:00');
            $table->string('lunch_start', 5)->default('12:00');
            $table->string('lunch_end', 5)->default('13:00');
            $table->string('closing_time', 5)->default('19:00');
            $table->boolean('operating_monday')->default(true);
            $table->boolean('operating_tuesday')->default(true);
            $table->boolean('operating_wednesday')->default(false);
            $table->boolean('operating_thursday')->default(true);
            $table->boolean('operating_friday')->default(true);
            $table->boolean('operating_saturday')->default(true);
            $table->boolean('operating_sunday')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn([
                'opening_time', 'lunch_start', 'lunch_end', 'closing_time',
                'operating_monday', 'operating_tuesday', 'operating_wednesday', 'operating_thursday',
                'operating_friday', 'operating_saturday', 'operating_sunday',
            ]);
        });
    }
};
