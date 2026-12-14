<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * load_estimated_wh: house energy estimated while the inverter, on grid, reported 0 W
     * (it cannot measure loads below ~150 W there). grid_present_seconds: time with grid
     * voltage at the inverter, so the inverter's own use can be valued with the current
     * setting for every period, old ones included.
     */
    public function up(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            $table->double('load_estimated_wh')->nullable();
            $table->integer('grid_present_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('summaries', function (Blueprint $table) {
            $table->dropColumn(['load_estimated_wh', 'grid_present_seconds']);
        });
    }
};
