<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Models\PaymentMethod;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/payment-methods: the payment dialog's method chips, in order, for the terminal to cache
 * (spec §10). [{code, name, kind, reference_label, allows_change}]
 */
final class PaymentMethodsController
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => PaymentMethod::query()->chips()->get()
            ->map(fn (PaymentMethod $m): array => [
                'code' => $m->code,
                'name' => $m->name,
                'kind' => $m->kind->value,
                'reference_label' => $m->reference_label,
                'allows_change' => $m->allows_change,
            ])->values()->all()]);
    }
}
