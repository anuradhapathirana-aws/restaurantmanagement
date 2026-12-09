<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Actions\TakePayment;
use App\Modules\Billing\Http\Requests\TakePaymentRequest;
use App\Modules\Billing\Http\Resources\SplitResource;
use App\Modules\Billing\Support\BillPaper;
use App\Modules\Orders\Http\Resources\OrderDetailResource;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/orders/{order}/payments (spec §10). Idempotent: a retry returns the first receipt.
 * The answer carries the receipt (for "Payment complete"), the order as it is now and the split.
 */
final class PaymentController
{
    public function __invoke(TakePaymentRequest $request, Order $order, TakePayment $pay, BillPaper $paper): JsonResponse
    {
        $terminal = CurrentTerminal::of($request);
        $staff = CurrentStaff::user($request);
        $result = $pay->handle($order, $terminal, $staff, $request->validated());
        $receipt = $result['receipt'];

        return response()->json(['data' => [
            'receipt' => [
                'id' => $receipt->getKey(),
                'number' => $receipt->number,
                'total' => $receipt->total,
                'change' => $receipt->change_given,
                'part' => $result['split'] === null ? null : $receipt->part?->part_no,
                'methods' => $receipt->payments()->with('method')->get()->map(fn ($p): string => $p->method->name)->values()->all(),
                'paper' => $paper->for($result['order'], $terminal, $staff, $receipt),
            ],
            'order' => OrderDetailResource::make($result['order'])->toArray($request),
            'split' => $result['split'] === null ? null : SplitResource::make($result['split'])->toArray($request),
        ]]);
    }
}
