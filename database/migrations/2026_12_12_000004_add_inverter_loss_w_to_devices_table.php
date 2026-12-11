<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            // The inverter's own draw from the grid while the grid is connected (watts).
            $table->unsignedSmallInteger('inverter_loss_w')->default(100);
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('inverter_loss_w');
        });
    }
};
