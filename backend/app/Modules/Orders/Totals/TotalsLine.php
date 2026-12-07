<?php

namespace App\Modules\Orders\Totals;

/** One line as the totals see it: unit price incl. options, quantity, line discount %, tax rate. */
final readonly class TotalsLine
{
    public function __construct(
        public string $unitPrice,
        public int $quantity,
        public string $discountPercent,
        public string $taxRateId,
        public string $taxRate,
    ) {}
}
