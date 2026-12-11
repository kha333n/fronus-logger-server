<?php

namespace App\Support;

/**
 * The inverter does not report grid import, so it is estimated:
 *
 * - line mode (L): the grid carries the load, any battery charging that solar
 *   does not cover, and the inverter's own use;
 * - any other mode with grid voltage present: only the inverter's own use (it
 *   keeps drawing from the grid even while running from the battery);
 * - no grid voltage at the inverter's input (outage, or cut by a relay): nothing.
 *
 * Grid presence comes from the voltage the inverter measures at its input, not
 * from the logger's relay state, so it is right with or without a relay wired.
 *
 * $lossW is the inverter's own use (devices.inverter_loss_w, default 100 W).
 * flows() splits the same reading into where the power came from and went.
 */
class GridEstimate
{
    public static function watts(
        ?string $mode, ?float $loadW, ?float $battV, ?float $chgA, ?float $pvW,
        ?float $gridV = null, bool $gridConnected = true, int $lossW = 0,
    ): float {
        $f = self::flows($mode, $loadW, $battV, $chgA, null, $pvW, $gridV, $lossW);

        return round($f['house_grid'] + $f['grid_batt'] + $f['own_use'], 1);
    }

    /**
     * Where each watt came from and went, for one reading:
     *
     *   house_sun + house_batt + house_grid = the house load
     *   sun_batt + grid_batt               = battery charging
     *   own_use                            = the inverter's own grid draw
     *
     * Line mode: the grid carries the house; solar charges the battery first and
     * the grid covers the rest of the charging. Other modes: solar runs the house
     * first and the battery covers the rest; charging comes from solar.
     *
     * @return array{house_sun: float, house_batt: float, house_grid: float, sun_batt: float, grid_batt: float, own_use: float}
     */
    public static function flows(
        ?string $mode, ?float $loadW, ?float $battV, ?float $chgA, ?float $disA, ?float $pvW,
        ?float $gridV, int $lossW,
    ): array {
        $load = max(0.0, $loadW ?? 0);
        $pv = max(0.0, $pvW ?? 0);
        $charge = max(0.0, ($battV ?? 0) * ($chgA ?? 0));
        $ownUse = ($gridV ?? 0) > 100 ? (float) $lossW : 0.0;

        if ($mode === 'L') {
            return [
                'house_sun' => 0.0, 'house_batt' => 0.0, 'house_grid' => $load,
                'sun_batt' => min($charge, $pv), 'grid_batt' => max(0.0, $charge - $pv), 'own_use' => $ownUse,
            ];
        }
        $houseSun = min($load, $pv);

        return [
            'house_sun' => $houseSun, 'house_batt' => $load - $houseSun, 'house_grid' => 0.0,
            'sun_batt' => $charge, 'grid_batt' => 0.0, 'own_use' => $ownUse,
        ];
    }
}
