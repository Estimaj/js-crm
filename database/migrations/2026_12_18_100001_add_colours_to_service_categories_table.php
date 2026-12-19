<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Background and text hex, in assignment order.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const PALETTE = [
        ['#eef4ed', '#4f6b4e'],
        ['#f4eee7', '#7a5438'],
        ['#f9f1e5', '#7d5a17'],
        ['#f1eeea', '#5f564f'],
        ['#f8ece6', '#8a4b32'],
        ['#f0f4e4', '#5a6a2b'],
        ['#e6f2f1', '#2f6663'],
        ['#eaeef4', '#4a5a6e'],
        ['#f9eef1', '#8a4a5c'],
        ['#f2ecf6', '#6b4a7a'],
        ['#e2ece2', '#3f5c4a'],
        ['#ebe0d4', '#6b4a30'],
        ['#f0e2c4', '#6e4f12'],
        ['#e4dfd9', '#4f4740'],
        ['#efd6c7', '#743d27'],
        ['#dfe8c6', '#4a5a20'],
        ['#d1e8e6', '#24524f'],
        ['#d9e1eb', '#3b4a5c'],
        ['#f0d9e0', '#74394a'],
        ['#e4d7ec', '#583a66'],
        ['#f5f9f3', '#5d7a5a'],
        ['#faf6f1', '#8a6447'],
        ['#fcf7ee', '#8c6a25'],
        ['#f8f6f3', '#6e655d'],
        ['#fcf4ef', '#9c5d40'],
        ['#f8faf1', '#687a36'],
        ['#f3faf9', '#3c7a76'],
        ['#f5f7fa', '#5b6c82'],
        ['#fcf6f8', '#9c5b6c'],
        ['#f9f6fb', '#7f5f92'],
        ['#d6e4d4', '#35503e'],
        ['#e3d4c3', '#5e4128'],
        ['#e8d7aa', '#5f430c'],
        ['#d8d1c9', '#3f3832'],
        ['#e7c3ae', '#5f2e1c'],
        ['#cfdcab', '#3a4a14'],
        ['#bcdcd8', '#1b4140'],
        ['#c8d4e2', '#2e3b4b'],
        ['#e6c3cd', '#5f2a38'],
        ['#d2bfdf', '#442c52'],
    ];

    /**
     * Every category has a background and a text colour. The columns are added empty, each existing category (archived
     * ones included) is coloured in creation order by the palette's rule, and only then both become required.
     *
     * The palette and the rule are a frozen copy of `App\Support\CategoryPalette` as it was on this date, not a call
     * to it, so a later retune of the palette never changes what re-running this migration does to existing categories.
     */
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('background_colour', 7)->nullable();
            $table->string('text_colour', 7)->nullable();
        });

        $uses = [];

        foreach (DB::table('service_categories')->orderBy('id')->pluck('id') as $id) {
            [$background, $text] = $this->next($uses);
            $uses[$background] = ($uses[$background] ?? 0) + 1;

            DB::table('service_categories')->where('id', $id)->update([
                'background_colour' => $background,
                'text_colour' => $text,
            ]);
        }

        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('background_colour', 7)->nullable(false)->change();
            $table->string('text_colour', 7)->nullable(false)->change();
        });
    }

    /**
     * The first colour no category uses, and when all are used the one the fewest use, ties to the earlier colour.
     *
     * @param  array<string, int>  $uses  how many categories use each background hex
     * @return array{0: string, 1: string} background and text hex
     */
    private function next(array $uses): array
    {
        $chosen = self::PALETTE[0];
        $fewest = PHP_INT_MAX;

        foreach (self::PALETTE as $colour) {
            $count = $uses[$colour[0]] ?? 0;

            if ($count === 0) {
                return $colour;
            }

            if ($count < $fewest) {
                $fewest = $count;
                $chosen = $colour;
            }
        }

        return $chosen;
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropColumn(['background_colour', 'text_colour']);
        });
    }
};
