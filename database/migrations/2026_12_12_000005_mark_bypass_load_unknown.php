<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            $table->float('load_unknown_seconds')->nullable();   // time the inverter could not measure the load
        });
        // Readings already stored with the bypass zeros: mark them "not measured".
        DB::table('readings')
            ->where('mode', 'L')->where('load_w', 0)->where('load_va', 0)->where('load_pct', 0)->where('out_v', '>', 100)
            ->update(['load_w' => null, 'load_va' => null, 'load_pct' => null]);
    }

    public function down(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            $table->dropColumn('load_unknown_seconds');
        });
    }
};
