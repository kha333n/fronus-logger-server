<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Undo 000005. The line-mode zero load was real (the load left the inverter's
 * output; grid voltage rose when it went and dropped when it came back), so the
 * zeros are restored and the "not measured" column is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('readings')
            ->where('mode', 'L')->whereNull('load_w')->whereNull('load_va')->whereNull('load_pct')->where('out_v', '>', 100)
            ->update(['load_w' => 0, 'load_va' => 0, 'load_pct' => 0]);

        if (Schema::hasColumn('summaries', 'load_unknown_seconds')) {
            Schema::table('summaries', function (Blueprint $table) {
                $table->dropColumn('load_unknown_seconds');
            });
        }
    }

    public function down(): void {}
};
