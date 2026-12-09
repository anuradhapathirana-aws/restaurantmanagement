<?php

namespace Database\Seeders;

use App\Modules\Billing\Enums\PaymentMethodKind;
use App\Modules\Billing\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * The prototype's payment methods (spec §10, PAY_LABEL, REF_LABEL), in their chip order. Seeded on
 * every installation; the client edits them in Admin → Payment methods. A method that already
 * exists (switched off counts) is left alone, so a rerun never changes the client's edits.
 */
class PaymentMethodSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: PaymentMethodKind, 3: string|null}> */
    private const METHODS = [
        ['cash', 'Cash', PaymentMethodKind::Cash, null],
        ['visa', 'Visa', PaymentMethodKind::Card, null],
        ['master', 'Mastercard', PaymentMethodKind::Card, null],
        ['amex', 'AMEX', PaymentMethodKind::Card, null],
        ['bank', 'Bank transfer', PaymentMethodKind::Bank, 'Transfer reference'],
        ['cheque', 'Cheque', PaymentMethodKind::Cheque, 'Cheque number and bank'],
        ['voucher', 'Voucher', PaymentMethodKind::Voucher, 'Voucher code'],
        ['room', 'Charge to room', PaymentMethodKind::RoomCharge, null],
    ];

    public function run(): void
    {
        foreach (self::METHODS as $sort => [$code, $name, $kind, $reference]) {
            if (PaymentMethod::withTrashed()->where('code', $code)->exists()) {
                continue;
            }
            PaymentMethod::query()->create([
                'code' => $code,
                'name' => $name,
                'kind' => $kind,
                'reference_label' => $reference,
                'allows_change' => $kind === PaymentMethodKind::Cash,
                'opens_drawer' => $kind === PaymentMethodKind::Cash,
                'sort' => $sort + 1,
            ]);
        }
    }
}
