<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Http\Resources\OrderDetailResource;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/orders/{order}: an order of this outlet, to open it in the cart (F6). */
final class ShowOrderController
{
    public function __invoke(Request $request, Order $order): JsonResponse
    {
        abort_unless(CurrentStaff::user($request)->can('orders.bill'), 403);
        abort_unless($order->outlet_id === CurrentTerminal::of($request)->outlet_id, 404);

        return OrderDetailResource::make($order)->response($request);
    }
}
