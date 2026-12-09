<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Actions\PrintBill;
use App\Modules\Billing\Support\BillPaper;
use App\Modules\Orders\Http\Resources\OrderDetailResource;
use App\Modules\Orders\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/orders/{order}/bill (spec §10, Print bill): orders.bill, so waiters too. Answers with the bill paper and the printer it went to. */
final class BillController
{
    public function __invoke(Request $request, Order $order, PrintBill $print, BillPaper $paper): JsonResponse
    {
        $staff = CurrentStaff::user($request);
        abort_unless($staff->can('orders.bill'), 403);
        $terminal = CurrentTerminal::of($request);
        $printed = $print->handle($order, $terminal, $staff);

        return response()->json(['data' => [
            'order' => OrderDetailResource::make($printed)->toArray($request),
            'paper' => $paper->for($printed, $terminal, $staff),
            // "Printed on the counter printer." Null when the terminal has no receipt printer on.
            'printer' => $terminal->receiptPrinter?->is_active ? $terminal->receiptPrinter->name : null,
        ]]);
    }
}
