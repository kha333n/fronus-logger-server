<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ts');                  // unix seconds, UTC
            $table->float('grid_v')->nullable();
            $table->float('grid_hz')->nullable();
            $table->float('out_v')->nullable();
            $table->float('out_hz')->nullable();
            $table->float('load_va')->nullable();
            $table->float('load_w')->nullable();
            $table->float('load_pct')->nullable();
            $table->float('bus_v')->nullable();
            $table->float('batt_v')->nullable();
            $table->float('batt_chg_a')->nullable();
            $table->float('batt_dis_a')->nullable();
            $table->float('soc')->nullable();
            $table->float('temp_c')->nullable();
            $table->float('pv_v')->nullable();
            $table->float('pv_a')->nullable();
            $table->float('pv_w')->nullable();
            $table->char('mode', 1)->nullable();               // QMOD letter
            $table->boolean('load_on')->default(false);
            $table->boolean('charging')->default(false);
            $table->boolean('scc_charging')->default(false);
            $table->boolean('ac_charging')->default(false);
            $table->boolean('warning')->default(false);
            $table->boolean('fault')->default(false);
            $table->boolean('grid_connected')->default(false);
            $table->unique(['device_id', 'ts']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readings');
    }
};
