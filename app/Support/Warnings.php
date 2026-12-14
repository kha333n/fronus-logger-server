<?php

namespace App\Support;

/**
 * Decodes the inverter's QPIWS warning bits (Voltronic PI30). Bit numbers follow
 * ESPHome's pipsolar component. Severity "info" marks bits that are normal in
 * some situations (e.g. bit 0 is set at night on some units).
 */
class Warnings
{
    public const BITS = [
        0 => ['power_loss', 'info', 'No solar input'],   // set whenever panel voltage is below ~50 V: every night; not tracked (IGNORED)
        1 => ['inverter_fault', 'fault', 'Inverter fault'],
        2 => ['bus_over', 'fault', 'DC bus voltage too high'],
        3 => ['bus_under', 'fault', 'DC bus voltage too low'],
        4 => ['bus_soft_fail', 'fault', 'DC bus soft start failed'],
        5 => ['line_fail', 'info', 'Grid lost'],   // an alert only with low battery: GRID_LOST_LOW
        6 => ['output_short', 'fault', 'Output short circuit'],
        7 => ['inverter_voltage_low', 'fault', 'Inverter output voltage too low'],
        8 => ['inverter_voltage_high', 'fault', 'Inverter output voltage too high'],
        9 => ['over_temperature', 'warning', 'Over temperature'],
        10 => ['fan_lock', 'warning', 'Fan locked'],
        11 => ['battery_voltage_high', 'warning', 'Battery voltage too high'],
        12 => ['battery_low_alarm', 'warning', 'Battery low'],
        14 => ['battery_under_shutdown', 'fault', 'Battery shut down (too low)'],
        15 => ['battery_derating', 'warning', 'Battery derating'],
        16 => ['over_load', 'warning', 'Overload'],
        17 => ['eeprom_failed', 'warning', 'EEPROM fault'],
        18 => ['inverter_over_current', 'fault', 'Inverter over current'],
        19 => ['inverter_soft_failed', 'fault', 'Inverter soft start failed'],
        20 => ['self_test_failed', 'fault', 'Self test failed'],
        21 => ['op_dc_voltage_over', 'fault', 'DC voltage on output too high'],
        22 => ['battery_open', 'fault', 'Battery disconnected'],
        23 => ['current_sensor_failed', 'fault', 'Current sensor failed'],
        24 => ['battery_short', 'fault', 'Battery short circuit'],
        25 => ['power_limit', 'warning', 'Power limit reached'],
        26 => ['pv_voltage_high', 'warning', 'PV voltage too high'],
        27 => ['mppt_overload_fault', 'fault', 'Solar charger overload fault'],
        28 => ['mppt_overload', 'warning', 'Solar charger overload'],
        29 => ['battery_too_low_to_charge', 'warning', 'Battery too low to charge'],
        30 => ['dc_dc_over_current', 'fault', 'DC-DC over current'],
        33 => ['low_pv_energy', 'info', 'Low solar energy'],
        34 => ['high_ac_input_soft_start', 'warning', 'High AC input during soft start'],
        35 => ['battery_equalization', 'info', 'Battery equalisation'],
    ];

    /** Bits that are not alerts on this inverter: power_loss is just "no panel voltage", i.e. every night. */
    public const IGNORED = ['power_loss'];

    public const OFFLINE = ['logger_offline', 'warning', 'Logger offline (no data for 2 minutes)'];

    /** Grid lost while the battery is at or below the user's threshold (devices.grid_lost_alert_soc). */
    public const GRID_LOST_LOW = ['grid_lost_low_battery', 'warning', 'Grid lost with low battery'];

    /** @return array<string, string> code => severity for every set bit */
    public static function active(?string $bits): array
    {
        $active = [];
        foreach (str_split((string) $bits) as $i => $bit) {
            if ($bit === '1' && isset(self::BITS[$i]) && ! in_array(self::BITS[$i][0], self::IGNORED, true)) {
                [$code, $severity] = self::BITS[$i];
                $active[$code] = $severity;
            }
        }

        return $active;
    }

    public static function title(string $code): string
    {
        foreach ([...self::BITS, self::OFFLINE, self::GRID_LOST_LOW] as [$c, , $title]) {
            if ($c === $code) {
                return $title;
            }
        }

        return $code;
    }
}
