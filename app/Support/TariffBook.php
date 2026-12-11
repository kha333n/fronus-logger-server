<?php

namespace App\Support;

use App\Models\Device;
use App\Models\Tariff;

/** Looks up the price in force at a given time. */
class TariffBook
{
    /** @var list<Tariff> oldest first */
    private array $rates;

    public function __construct(Device $device)
    {
        $this->rates = $device->tariffs()->orderBy('effective_from')->orderBy('id')->get()->all();
        if ($this->rates === [] && $device->tariff_per_kwh !== null) {
            // A price without history applies to everything.
            $this->rates = [new Tariff(['rate_per_kwh' => $device->tariff_per_kwh, 'effective_from' => 0])];
        }
    }

    public function isEmpty(): bool
    {
        return $this->rates === [];
    }

    /** Price at $ts; before the first known price, the first one is used. */
    public function rateAt(int $ts): ?float
    {
        if ($this->rates === []) {
            return null;
        }
        $rate = $this->rates[0]->rate_per_kwh;
        foreach ($this->rates as $t) {
            if ($t->effective_from > $ts) {
                break;
            }
            $rate = $t->rate_per_kwh;
        }

        return $rate;
    }
}
