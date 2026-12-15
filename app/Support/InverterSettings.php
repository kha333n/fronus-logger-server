<?php

namespace App\Support;

/**
 * The inverter's settings as the app shows them, the few it may change, and
 * their translation between the API (words: "solar_only", "on") and the
 * logger (the inverter's codes).
 *
 * The app may change what was tested on the inverter (15 Dec 2026, see the
 * firmware repo's docs/INVERTER-SETTINGS.md): the priorities, input range,
 * grid charging current and the on/off options. Max charging current is
 * refused by the inverter with its BMS battery type, so it is only shown. The
 * battery switch points are not shown at all: with a LiFePO4 battery the
 * inverter uses percentages for them, which it does not report, so the volts
 * it does report are not in use.
 *
 * The codes for the two priorities differ between inverter firmwares, so they
 * live in config/fronus.php (inverter_codes) and can be corrected without code.
 */
class InverterSettings
{
    /** Inverter settings with on/off values, sent by the logger as 1/0. */
    public const FLAGS = [
        'buzzer' => ['Buzzer', 'Beeps for warnings and key presses.'],
        'backlight' => ['Screen backlight', 'Keeps the inverter display lit.'],
        'source_alarm' => ['Beep when grid is lost', 'Beeps when the main power source drops.'],
        'lcd_return' => ['Display returns to main screen', 'Goes back to the main screen after a minute.'],
        'power_saving' => ['Power saving', 'Turns the output off when there is almost no load.'],
        'overload_restart' => ['Restart after overload', 'Tries again by itself after shutting down for overload.'],
        'over_temp_restart' => ['Restart after overheating', 'Tries again by itself after cooling down.'],
        'overload_bypass' => ['Overload bypass', 'Moves the load to the grid when the inverter is overloaded.'],
        'fault_record' => ['Record fault codes', 'Keeps a history of faults in the inverter.'],
        'led_light' => ['RGB light', 'The coloured light on the inverter that shows its mode.'],
    ];

    /** On/off options the app may not change: power saving has no LCD program on this model. */
    public const FLAGS_READ_ONLY = ['power_saving'];

    /** Battery type codes as the inverter's LCD names them (program 05). Read-only in the app. */
    public const BATTERY_TYPES = [0 => 'AGM', 1 => 'Flooded', 2 => 'User defined', 6 => 'LiFePO4 (LIL)'];

    /** Settings the app may change besides the on/off options. The logger refuses all others too. */
    public const EDITABLE = ['output_priority', 'charger_priority', 'input_range', 'max_ac_charge_a'];

    /** Reported but not shown: not what the inverter uses with a LiFePO4 battery (it uses %). */
    public const HIDDEN = ['back_to_grid_v', 'back_to_battery_v', 'cutoff_v'];

    /** Keys the app may change. */
    public static function keys(): array
    {
        return [...self::EDITABLE, ...array_diff(array_keys(self::FLAGS), self::FLAGS_READ_ONLY)];
    }

    /** How to draw the settings the app may change (see describe()), in describe() order. */
    public static function options(): array
    {
        return array_intersect_key(self::describe(), array_flip(self::keys()));
    }

    /** Labels, units and value names for every setting the app shows, editable or not. */
    public static function display(): array
    {
        return array_diff_key(self::describe(), array_flip(self::HIDDEN));
    }

    /**
     * What the app needs to draw each setting: label, group, type, allowed values
     * (API form), display names, and a one-line explanation.
     */
    private static function describe(): array
    {
        $codes = config('fronus.inverter_codes');
        $volts = fn (float $from, float $to, float $step) => array_map(
            fn ($i) => round($from + $i * $step, 1), range(0, (int) round(($to - $from) / $step)),
        );

        $options = [
            'output_priority' => [
                'label' => 'Power the house from', 'group' => 'Priorities', 'type' => 'choice',
                'values' => array_keys($codes['output_priority']),
                'labels' => ['sbu' => 'Solar, battery, then grid', 'solar_first' => 'Solar, then grid', 'utility_first' => 'Grid first'],
                'help' => 'Which source runs the house first.',
            ],
            'charger_priority' => [
                'label' => 'Charge the battery from', 'group' => 'Priorities', 'type' => 'choice',
                'values' => array_keys($codes['charger_priority']),
                'labels' => ['solar_only' => 'Solar only', 'solar_first' => 'Solar first', 'solar_and_grid' => 'Solar and grid'],
                'help' => 'Solar only never charges from the grid.',
            ],
            'max_charge_a' => [
                'label' => 'Max charging current', 'group' => 'Charging', 'type' => 'number', 'unit' => 'A',
                'values' => range(10, 120, 10),
                'help' => 'Total from solar and grid together. Set on the inverter: with the battery\'s BMS it refuses changes from here.',
            ],
            'max_ac_charge_a' => [
                'label' => 'Max grid charging current', 'group' => 'Charging', 'type' => 'number', 'unit' => 'A',
                'values' => [2, 10, 20, 30, 40, 50, 60],   // what this inverter lists (QMUCHGCR)
                'help' => 'Limit when the battery charges from the grid.',
            ],
            'bulk_v' => [
                'label' => 'Bulk charging voltage', 'group' => 'Charging', 'type' => 'number', 'unit' => 'V',
                'values' => $volts(48.0, 58.4, 0.1),
                'help' => 'Charges at full current up to this voltage.',
            ],
            'float_v' => [
                'label' => 'Float voltage', 'group' => 'Charging', 'type' => 'number', 'unit' => 'V',
                'values' => $volts(48.0, 58.4, 0.1),
                'help' => 'Holds a full battery at this voltage.',
            ],
            'back_to_grid_v' => [
                'label' => 'Switch to grid at', 'group' => 'Battery', 'type' => 'number', 'unit' => 'V',
                'values' => $volts(44.0, 51.0, 1.0),
                'help' => 'In SBU, the house moves to the grid when the battery falls to this.',
            ],
            'back_to_battery_v' => [
                'label' => 'Back to battery at', 'group' => 'Battery', 'type' => 'number', 'unit' => 'V',
                'values' => [0, ...$volts(48.0, 58.0, 1.0)],
                'labels' => ['0' => 'Battery full'],
                'help' => 'In SBU, the house returns to the battery once it is charged to this.',
            ],
            'cutoff_v' => [
                'label' => 'Low battery cut-off', 'group' => 'Battery', 'type' => 'number', 'unit' => 'V',
                'values' => $volts(40.0, 48.0, 0.1),
                'help' => 'The inverter stops using the battery below this.',
            ],
            'input_range' => [
                'label' => 'Grid input range', 'group' => 'Inverter', 'type' => 'choice',
                'values' => ['appliance', 'ups'],
                'labels' => ['appliance' => 'Appliance (90-280 V)', 'ups' => 'UPS (170-280 V)'],
                'help' => 'UPS switches faster but accepts a narrower grid voltage.',
            ],
        ];
        $options['battery_type'] = [
            'label' => 'Battery type', 'group' => 'Battery', 'type' => 'choice',
            'values' => array_values(self::BATTERY_TYPES), 'help' => 'Set on the inverter.',
        ];
        foreach (self::FLAGS as $key => [$label, $help]) {
            $options[$key] = [
                'label' => $label, 'group' => 'Inverter', 'type' => 'choice',
                'values' => ['on', 'off'], 'labels' => ['on' => 'On', 'off' => 'Off'], 'help' => $help,
            ];
        }

        // Always a JSON object: PHP would send ['0' => ...] as a list.
        return array_map(fn ($o) => isset($o['labels']) ? [...$o, 'labels' => (object) $o['labels']] : $o, $options);
    }

    /** Validation rules for a PUT, in API form. */
    public static function rules(): array
    {
        return array_map(fn ($o) => ['sometimes', 'in:'.implode(',', $o['values'])], self::options());
    }

    /** API values → the codes the logger sends to the inverter. Unknown keys pass through. */
    public static function toCodes(array $values): array
    {
        $codes = config('fronus.inverter_codes');
        foreach ($values as $key => $value) {
            $values[$key] = match (true) {
                isset($codes[$key]) => $codes[$key][$value],
                $key === 'input_range' => $value === 'ups' ? 1 : 0,
                isset(self::FLAGS[$key]) => $value === 'on' ? 1 : 0,
                default => $value,
            };
        }

        return $values;
    }

    /** Logger codes → API values. A code with no name stays a number, so nothing is hidden. */
    public static function toApi(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }
        $codes = config('fronus.inverter_codes');
        foreach ($values as $key => $value) {
            if ($value === null) {
                continue;
            }
            $values[$key] = match (true) {
                isset($codes[$key]) => array_search((int) $value, $codes[$key], true) ?: (int) $value,
                $key === 'input_range' => (int) $value === 1 ? 'ups' : 'appliance',
                $key === 'battery_type' => self::BATTERY_TYPES[(int) $value] ?? 'Type '.(int) $value,
                isset(self::FLAGS[$key]) => $value ? 'on' : 'off',
                default => $value,
            };
        }

        return $values;
    }

    /** The inverter's settings from a reported array, in API form, without the hidden ones. */
    public static function current(?array $settings): array
    {
        $keys = array_keys(self::display());

        return self::toApi(array_intersect_key($settings ?? [], array_flip($keys))) ?? [];
    }
}
