<?php

use App\Support\CategoryPalette;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every category has a background and a text colour. The columns are added empty, each existing category (archived
     * ones included) is coloured in creation order by the palette's rule, and only then both become required.
     */
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('background_colour', 7)->nullable();
            $table->string('text_colour', 7)->nullable();
        });

        $inUse = [];

        foreach (DB::table('service_categories')->orderBy('id')->pluck('id') as $id) {
            $colour = CategoryPalette::next($inUse);
            $inUse[] = $colour['background'];

            DB::table('service_categories')->where('id', $id)->update([
                'background_colour' => $colour['background'],
                'text_colour' => $colour['text'],
            ]);
        }

        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('background_colour', 7)->nullable(false)->change();
            $table->string('text_colour', 7)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn(['background_colour', 'text_colour']);
        });
    }
};
