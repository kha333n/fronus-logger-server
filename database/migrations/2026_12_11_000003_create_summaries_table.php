<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('period', 4);                       // "5min", "hour" or "day"
            $table->unsignedBigInteger('period_start');        // unix seconds of the local hour/day start
            $table->unsignedInteger('samples');
            $table->unsignedInteger('covered_seconds');        // time the readings account for
            $table->float('pv_wh')->nullable();
            $table->float('load_wh')->nullable();
            $table->float('batt_charge_wh')->nullable();
            $table->float('batt_discharge_wh')->nullable();
            $table->float('pv_w_max')->nullable();
            $table->float('pv_w_avg')->nullable();
            $table->float('load_w_max')->nullable();
            $table->float('load_w_avg')->nullable();
            $table->float('grid_wh')->nullable();      // estimated grid import
            $table->float('grid_w_avg')->nullable();   // estimated
            $table->float('soc_min')->nullable();
            $table->float('soc_max')->nullable();
            $table->float('soc_avg')->nullable();
            $table->float('soc_end')->nullable();
            $table->float('batt_v_min')->nullable();
            $table->float('batt_v_max')->nullable();
            $table->float('batt_v_avg')->nullable();
            $table->float('grid_v_min')->nullable();
            $table->float('grid_v_max')->nullable();
            $table->float('grid_v_avg')->nullable();
            $table->float('temp_c_max')->nullable();
            $table->float('battery_mode_seconds')->nullable();
            $table->float('line_mode_seconds')->nullable();
            $table->float('grid_relay_off_seconds')->nullable();
            $table->timestamps();
            $table->unique(['device_id', 'period', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('summaries');
    }
};
