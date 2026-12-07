<?php

namespace App\Strategies;

use App\Contracts\TaxStrategy;

final class PanamaItbmsStrategy implements TaxStrategy
{
    private const RATE = 0.07;

    public function calculate(float $subtotal): float
    {
        return round($subtotal * self::RATE, 2);
    }

    public function label(): string
    {
        return 'ITBMS (7%)';
    }
}
