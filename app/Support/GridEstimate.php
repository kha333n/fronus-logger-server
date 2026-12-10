<?php

namespace App\Support;

/**
 * The inverter does not report grid import. Estimate it from the energy balance:
 * in line mode (L) the grid carries the load plus any battery charging that solar
 * does not cover. In other modes the grid supplies (almost) nothing. The
 * inverter's own standby draw is not included.
 */
class GridEstimate
{
    public static function watts(?string $mode, ?float $loadW, ?float $battV, ?float $chgA, ?float $pvW): float
    {
        if ($mode !== 'L') {
            return 0.0;
        }
        $charge = ($battV ?? 0) * ($chgA ?? 0);

        return round(max(0.0, ($loadW ?? 0) + max(0.0, $charge - ($pvW ?? 0))), 1);
    }
}
