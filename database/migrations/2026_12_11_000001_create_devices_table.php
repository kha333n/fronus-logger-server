<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();          // ESPHome device name, e.g. "fronus-inverter"
            $table->string('model', 64)->nullable();       // inverter model from QMN
            $table->string('firmware', 32)->nullable();    // logger firmware version
            $table->json('settings')->nullable();          // latest inverter + grid relay settings
            $table->string('warnings_raw', 64)->nullable();
            $table->unsignedBigInteger('dirty_since')->nullable(); // oldest unsummarised reading (unix)
            $table->json('network')->nullable();           // logger's LAN address for direct access by the app
            $table->json('desired_settings')->nullable();  // settings set from the app, sent to the logger
            $table->unsignedInteger('settings_rev')->default(0);   // bumped on every change from the app
            $table->unsignedInteger('applied_rev')->default(0);    // last revision the logger reported applying
            $table->decimal('tariff_per_kwh', 8, 2)->nullable();   // electricity price, for savings
            $table->string('currency', 8)->default('PKR');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
