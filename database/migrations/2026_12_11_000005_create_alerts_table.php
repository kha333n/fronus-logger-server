<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('code', 48);              // e.g. "battery_low_alarm", "logger_offline"
            $table->string('severity', 8);           // "fault", "warning" or "info"
            $table->unsignedBigInteger('started_at');
            $table->unsignedBigInteger('ended_at')->nullable();   // null while active
            $table->index(['device_id', 'ended_at']);
            $table->index(['device_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
