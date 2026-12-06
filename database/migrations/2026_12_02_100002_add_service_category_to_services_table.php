<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every Service has a category. The column is added empty and the foreign key
     * is set only after the rows are filled: a database that already has Services
     * puts them all in one placeholder category, "category example", which can be
     * renamed or emptied on the Categorias page.
     */
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('service_category_id')->nullable()->constrained('service_categories');
        });

        if (DB::table('services')->exists()) {
            $categoryId = DB::table('service_categories')->insertGetId([
                'name' => 'category example',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('services')->update(['service_category_id' => $categoryId]);
        }

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('service_category_id')->change();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_category_id');
        });
    }
};
