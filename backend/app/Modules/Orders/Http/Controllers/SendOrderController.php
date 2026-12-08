<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Actions\SendOrder;
use App\Modules\Orders\Http\Requests\SendOrderRequest;
use App\Modules\Orders\Http\Resources\SentOrderResource;
use Illuminate\Http\JsonResponse;

/** POST /api/orders/send: Send to kitchen & bar (spec §5). Idempotent: a retry returns the first answer. */
final class SendOrderController
{
    public function __invoke(SendOrderRequest $request, SendOrder $send): JsonResponse
    {
        /** @var array{order_id: string, order_type: string, note?: string|null, guest?: array<string, mixed>, buffet?: array{session_id: string, adults: int, children: int}, lines: list<array{id: string, menu_item_id: string, quantity: int, modifier_ids?: list<string>, note?: string|null}>} $data */
        $data = $request->validated();
        $result = $send->handle(CurrentTerminal::of($request), CurrentStaff::user($request), $data);

        return SentOrderResource::make($result)->response($request);
    }
}
