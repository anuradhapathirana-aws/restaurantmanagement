<?php

namespace App\Modules\Kitchen\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Kitchen\Actions\ReprintOrderTickets;
use App\Modules\Kitchen\Http\Resources\TicketPaperResource;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** An order's tickets for the Reprint dialog, and Reprint all (spec §5). */
final class OrderTicketsController
{
    /** GET /api/orders/{order}/tickets */
    public function index(Request $request, Order $order): JsonResponse
    {
        $this->authorize($request, $order);
        $tickets = KitchenTicket::query()->where('order_id', $order->getKey())->with(TicketPaper::RELATIONS)->inSendOrder()->get();

        return TicketPaperResource::collection($tickets)->response($request);
    }

    /** POST /api/orders/{order}/reprint (Idempotency-Key) */
    public function reprint(Request $request, Order $order, ReprintOrderTickets $reprint): JsonResponse
    {
        $this->authorize($request, $order);
        $tickets = $reprint->handle($order, CurrentStaff::user($request));

        return response()->json(['data' => ['tickets' => $tickets->pluck('number')->all()]]);
    }

    /** Only staff who may send, and only for an order of this terminal's outlet. */
    private function authorize(Request $request, Order $order): void
    {
        abort_unless(CurrentStaff::user($request)->can('orders.bill'), 403);
        abort_unless($order->outlet_id === CurrentTerminal::of($request)->outlet_id, 404);
    }
}
