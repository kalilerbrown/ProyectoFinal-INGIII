<?php

namespace App\Contracts;

interface TaxStrategy
{
    public function calculate(float $subtotal): float;

    public function label(): string;
}
