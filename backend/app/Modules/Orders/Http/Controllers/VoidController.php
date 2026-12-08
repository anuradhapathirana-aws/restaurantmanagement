<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use App\Modules\Orders\Actions\VoidOrder;
use App\Modules\Orders\Actions\VoidOrderLine;
use App\Modules\Orders\Http\Requests\VoidRequest;
use App\Modules\Orders\Http\Resources\OrderDetailResource;
use App\Modules\Orders\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Voids with a manager's approval (spec §9). Idempotent: a retry returns the first answer. The
 * answer carries the order as it is now, the VOID tickets (for the toast: "KOT-0040 printed at
 * the kitchen.") and the approver's name.
 */
final class VoidController
{
    /** POST /api/orders/{order}/lines/{line}/void */
    public function line(VoidRequest $request, Order $order, string $line, VoidOrderLine $void): JsonResponse
    {
        $result = $void->handle($order, $line, $request->validated('approval_id'), CurrentTerminal::of($request), CurrentStaff::user($request));

        return $this->answer($request, $result);
    }

    /** POST /api/orders/{order}/void */
    public function order(VoidRequest $request, Order $order, VoidOrder $void): JsonResponse
    {
        $result = $void->handle($order, $request->validated('approval_id'), CurrentTerminal::of($request), CurrentStaff::user($request));

        return $this->answer($request, $result);
    }

    /** @param array{order: Order, tickets: Collection<int, KitchenTicket>, approved_by: string} $result */
    private function answer(Request $request, array $result): JsonResponse
    {
        $result['tickets']->load(TicketPaper::RELATIONS);
        $paper = app(TicketPaper::class);

        return response()->json(['data' => [
            'order' => OrderDetailResource::make($result['order'])->toArray($request),
            'tickets' => $result['tickets']->map(fn (KitchenTicket $t): array => $paper->for($t))->values()->all(),
            'approved_by' => $result['approved_by'],
        ]]);
    }
}
