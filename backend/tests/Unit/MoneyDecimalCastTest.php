<?php

use Illuminate\Database\Eloquent\Model;

/*
 * Money is stored as decimal(12,2) and read through Laravel's `decimal:2` cast,
 * which uses brick/math. This guards rounding across framework/brick upgrades.
 */

function moneyModel(mixed $amount): Model
{
    $model = new class extends Model
    {
        protected $casts = ['amount' => 'decimal:2'];
    };

    return $model->setRawAttributes(['amount' => $amount]);
}

it('keeps two decimal places as a string', function (): void {
    expect(moneyModel('1650')->amount)->toBe('1650.00')
        ->and(moneyModel(1650)->amount)->toBe('1650.00');
});

it('rounds half up at the third decimal', function (mixed $raw, string $expected): void {
    expect(moneyModel($raw)->amount)->toBe($expected);
})->with([
    'half rounds up' => ['10.005', '10.01'],
    'below half rounds down' => ['10.004', '10.00'],
    'negative half rounds away from zero' => ['-10.005', '-10.01'],
    'large value' => ['9999999999.995', '10000000000.00'],
]);

it('does not leak binary float error into money', function (): void {
    expect(moneyModel(0.1 + 0.2)->amount)->toBe('0.30');
});

it('adds VAT and service charge on a decimal base without drift', function (): void {
    // LKR 8,260.00 after discount, 10% service, 18% VAT, as on the prototype bill
    $base = '8260.00';
    $service = moneyModel(bcmul($base, '0.10', 4))->amount;
    $vat = moneyModel(bcmul(bcadd($base, $service, 2), '0.18', 4))->amount;
    $total = moneyModel(bcadd(bcadd($base, $service, 2), $vat, 2))->amount;

    expect($service)->toBe('826.00')
        ->and($vat)->toBe('1635.48')
        ->and($total)->toBe('10721.48');
});
