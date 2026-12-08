<?php

use App\Modules\Orders\Totals\OrderTotals;
use App\Modules\Orders\Totals\Totals;
use App\Modules\Orders\Totals\TotalsLine;
use App\Modules\Orders\Totals\TotalsRules;
use Brick\Math\RoundingMode;

/*
 * The expected numbers come from the prototype's own totals() (demo-bistro-pos.html), run in
 * Node on these orders: RecalculateOrder must match it to the cent with the default settings
 * (configuration-plan.md §5). Service 10% on Dine-in, Buffet and Room service; VAT 18%.
 */

/** @param list<array{0: string, 1: int, 2?: string}> $lines */
function prototypeOrder(array $lines, string $service = '10.00', ?string $discountType = null, ?string $discountValue = null, ?TotalsRules $rules = null): Totals
{
    return (new OrderTotals)->calculate(
        array_map(fn (array $l): TotalsLine => new TotalsLine($l[0], $l[1], $l[2] ?? '0', 'vat', '18.00'), $lines),
        $discountType,
        $discountValue,
        $service,
        $rules ?? new TotalsRules,
    );
}

it('matches the prototype to the cent', function (array $lines, string $service, ?string $type, ?string $value, array $expected): void {
    $t = prototypeOrder($lines, $service, $type, $value);

    expect([$t->subtotal, $t->lineDiscountTotal, $t->orderDiscount, $t->service, $t->tax, $t->total])->toBe($expected)
        ->and($t->rounding)->toBe('0.00');
})->with([
    'dine-in, two dishes' => [[['1650', 2], ['1450', 1]], '10', null, null, ['4750.00', '0.00', '0.00', '475.00', '940.50', '6165.50']],
    'takeaway, no service' => [[['1650', 1], ['350', 3]], '0', null, null, ['2700.00', '0.00', '0.00', '0.00', '486.00', '3186.00']],
    'options and a line discount' => [[['2000', 1, '10'], ['750', 3], ['550', 1]], '10', null, null, ['4800.00', '200.00', '0.00', '460.00', '910.80', '5970.80']],
    'two line discounts' => [[['1850', 3, '15'], ['950', 1, '10'], ['2600', 1]], '10', null, null, ['9100.00', '927.50', '0.00', '817.25', '1618.16', '10607.91']],
    'percent order discount' => [[['1650', 2], ['2400', 1]], '10', 'percent', '10', ['5700.00', '0.00', '570.00', '513.00', '1015.74', '6658.74']],
    'amount order discount' => [[['1950', 1], ['1450', 2]], '0', 'amount', '500', ['4850.00', '0.00', '500.00', '0.00', '783.00', '5133.00']],
    'line and order discount' => [[['1750', 2, '5'], ['1200', 4]], '10', 'percent', '7.5', ['8300.00', '175.00', '609.38', '751.56', '1488.09', '9755.27']],
    'amount discount above what is left' => [[['450', 1]], '0', 'amount', '1000', ['450.00', '0.00', '450.00', '0.00', '0.00', '0.00']],
    'percent discount above 100' => [[['450', 1]], '0', 'percent', '150', ['450.00', '0.00', '450.00', '0.00', '0.00', '0.00']],
    'buffet' => [[['4500', 3], ['2200', 2], ['1200', 2]], '10', null, null, ['20300.00', '0.00', '0.00', '2030.00', '4019.40', '26349.40']],
    'odd cents' => [[['333.33', 3, '12.5'], ['199.99', 7]], '10', 'percent', '3', ['2399.92', '125.00', '68.25', '220.67', '436.92', '2864.26']],
]);

it('splits tax per rate, and the shares add up to net and service', function (): void {
    $t = (new OrderTotals)->calculate([
        new TotalsLine('1000', 1, '0', 'vat', '18.00'),
        new TotalsLine('500', 2, '0', 'exempt', '0.00'),
    ], 'percent', '10', '10', new TotalsRules);

    // net 1800, service 180; VAT on (900 + 90) = 178.20; exempt part has no tax.
    expect($t->net)->toBe('1800.00')
        ->and($t->taxLines['vat'])->toBe(['rate' => '18.00', 'taxable' => '990.00', 'tax' => '178.20'])
        ->and($t->taxLines['exempt'])->toBe(['rate' => '0.00', 'taxable' => '990.00', 'tax' => '0.00'])
        ->and($t->total)->toBe('2158.20');
});

it('rounds tax on each line with per_line', function (): void {
    $lines = [['10.05', 1], ['10.05', 1]];

    // Per bill: 20.10 × 18% = 3.618 → 3.62. Per line: 1.809 → 1.81, twice = 3.62; with 0.03 each: 0.0054 → 0.01 ×2 vs 0.0108 → 0.01.
    expect(prototypeOrder([['0.03', 1], ['0.03', 1]], '0')->tax)->toBe('0.01')
        ->and(prototypeOrder([['0.03', 1], ['0.03', 1]], '0', rules: new TotalsRules(taxPerLine: true))->tax)->toBe('0.02')
        ->and(prototypeOrder($lines, '0', rules: new TotalsRules(taxPerLine: true))->tax)->toBe('3.62');
});

it('takes tax out of tax-inclusive prices and does not add it', function (): void {
    $t = prototypeOrder([['1180', 1]], '0', rules: new TotalsRules(pricesIncludeTax: true));

    expect($t->tax)->toBe('180.00')->and($t->total)->toBe('1180.00');
});

it('leaves the service charge untaxed when service_charge_taxable is off', function (): void {
    $t = prototypeOrder([['1000', 1]], '10', rules: new TotalsRules(serviceTaxable: false));

    expect($t->service)->toBe('100.00')->and($t->tax)->toBe('180.00')->and($t->total)->toBe('1280.00');
});

it('rounds the bill to the cash step only for every payment', function (): void {
    $all = new TotalsRules(cashRoundAll: true, cashStep: 5);
    $down = new TotalsRules(cashRoundAll: true, cashStep: 10, cashRoundDown: true);

    expect(prototypeOrder([['1650', 2], ['1450', 1]], '10', rules: $all)->rounding)->toBe('-0.50')
        ->and(prototypeOrder([['1650', 2], ['1450', 1]], '10', rules: $down)->rounding)->toBe('-5.50');
});

it('follows money.rounding_mode', function (): void {
    // 12.5% of 1.00 = 0.125 of tax: half up 0.13, half even 0.12, down 0.12, up 0.13.
    $tax = fn (RoundingMode $mode): string => (new OrderTotals)->calculate([new TotalsLine('1.00', 1, '0', 'r', '12.50')], null, null, '0', new TotalsRules(roundingMode: $mode))->tax;

    expect($tax(RoundingMode::HalfUp))->toBe('0.13')
        ->and($tax(RoundingMode::HalfEven))->toBe('0.12')
        ->and($tax(RoundingMode::Down))->toBe('0.12')
        ->and($tax(RoundingMode::Up))->toBe('0.13');
});

it('gives an empty order all zeros', function (): void {
    $t = prototypeOrder([], '10');

    expect([$t->subtotal, $t->service, $t->tax, $t->total])->toBe(['0.00', '0.00', '0.00', '0.00']);
});
