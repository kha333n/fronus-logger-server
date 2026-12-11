<?php

namespace App\Support;

/**
 * The inverter does not report grid import, so it is estimated:
 *
 * - line mode (L): the grid carries the load, any battery charging that solar
 *   does not cover, and the inverter's own use;
 * - any other mode with the grid connected: only the inverter's own use (it
 *   keeps drawing from the grid even while running from the battery);
 * - grid absent or cut by the logger's relay: nothing.
 *
 * $lossW is the inverter's own use (devices.inverter_loss_w, default 100 W).
 */
class GridEstimate
{
    public static function watts(
        ?string $mode, ?float $loadW, ?float $battV, ?float $chgA, ?float $pvW,
        ?float $gridV = null, bool $gridConnected = true, int $lossW = 0,
    ): float {
        $gridPresent = $gridConnected && ($gridV ?? 0) > 100;
        if ($mode === 'L') {
            $charge = ($battV ?? 0) * ($chgA ?? 0);

            return round(max(0.0, ($loadW ?? 0) + max(0.0, $charge - ($pvW ?? 0))) + ($gridPresent ? $lossW : 0), 1);
        }

        return $gridPresent ? (float) $lossW : 0.0;
    }
}
