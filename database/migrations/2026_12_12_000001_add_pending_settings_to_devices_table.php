<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->json('pending_settings')->nullable();          // only the keys changed and not yet confirmed
            $table->timestamp('settings_applied_at')->nullable();  // when the logger last confirmed a revision
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['pending_settings', 'settings_applied_at']);
        });
    }
};
