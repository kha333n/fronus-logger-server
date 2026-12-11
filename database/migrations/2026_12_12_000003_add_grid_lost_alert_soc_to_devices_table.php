<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            // Alert when the grid is lost and the battery is at or below this %. Null: never.
            $table->unsignedTinyInteger('grid_lost_alert_soc')->nullable()->default(30);
        });
        // A grid cut on its own is no longer an alert, only a history entry.
        DB::table('alerts')->where('code', 'line_fail')->update(['severity' => 'info']);
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('grid_lost_alert_soc');
        });
    }
};
