<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Actions\SetLineDiscount;
use App\Modules\Orders\Actions\SetOrderDiscount;
use App\Modules\Orders\Http\Requests\LineDiscountRequest;
use App\Modules\Orders\Http\Requests\OrderDiscountRequest;
use App\Modules\Orders\Http\Resources\OrderDetailResource;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\JsonResponse;

/** Discounts on an order already on the server (spec §9, F9 D2). The answer is the order as it is now. */
final class DiscountController
{
    /** PUT /api/orders/{order}/discount: "Discount applied: 10% off. New total LKR x." */
    public function order(OrderDiscountRequest $request, Order $order, SetOrderDiscount $set): JsonResponse
    {
        /** @var array{type: string, value: string|int|float, reason_id?: string|null}|null $discount */
        $discount = $request->validated('discount');
        $order = $set->handle($order, $discount, $request->validated('discount_approval_id'), CurrentTerminal::of($request), CurrentStaff::user($request));

        return OrderDetailResource::make($order)->response($request);
    }

    /** PUT /api/orders/{order}/lines/{line}/discount */
    public function line(LineDiscountRequest $request, Order $order, string $line, SetLineDiscount $set): JsonResponse
    {
        $order = $set->handle($order, $line, (string) $request->validated('discount_percent'), $request->validated('discount_approval_id'), CurrentTerminal::of($request), CurrentStaff::user($request));

        return OrderDetailResource::make($order)->response($request);
    }
}
