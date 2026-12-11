<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where the energy came from and went (SummaryAccumulator). Rebuild with fronus:summarize. */
    private const COLUMNS = ['house_sun_wh', 'house_batt_wh', 'house_grid_wh', 'sun_batt_wh', 'grid_batt_wh', 'own_use_wh'];

    public function up(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->float($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
