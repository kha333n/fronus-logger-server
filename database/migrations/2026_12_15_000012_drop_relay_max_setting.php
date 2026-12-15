<?php

use App\Models\Device;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The relay now has one battery value (grid_on_soc, the reserve) plus a solar margin and a
     * minimum time between switches. Drop the old grid_off_soc from what is stored to send.
     */
    public function up(): void
    {
        $keep = array_flip(Device::remoteKeys());
        foreach (Device::all() as $device) {
            foreach (['desired_settings', 'pending_settings'] as $column) {
                if (is_array($device->{$column})) {
                    $device->{$column} = array_intersect_key($device->{$column}, $keep) ?: null;
                }
            }
            $device->saveQuietly();
        }
    }

    public function down(): void {}
};
