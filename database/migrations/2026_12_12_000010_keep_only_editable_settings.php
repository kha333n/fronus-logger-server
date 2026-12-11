<?php

use App\Models\Device;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Only the relay settings and the two inverter priorities may be sent to the
     * logger now; drop any other key from what is stored to send, so an old
     * desired value can never be re-sent (e.g. after a logger reset).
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
