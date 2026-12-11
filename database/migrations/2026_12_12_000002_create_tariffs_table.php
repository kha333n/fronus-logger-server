<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tariffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->decimal('rate_per_kwh', 8, 2);
            $table->string('currency', 8)->default('PKR');
            $table->unsignedBigInteger('effective_from');   // unix seconds; applies until the next row
            $table->timestamp('created_at')->nullable();
            $table->index(['device_id', 'effective_from']);
        });

        // A price set before history existed applies to all past data.
        foreach (DB::table('devices')->whereNotNull('tariff_per_kwh')->get() as $device) {
            DB::table('tariffs')->insert([
                'device_id' => $device->id,
                'rate_per_kwh' => $device->tariff_per_kwh,
                'currency' => $device->currency ?? 'PKR',
                'effective_from' => 0,
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tariffs');
    }
};
