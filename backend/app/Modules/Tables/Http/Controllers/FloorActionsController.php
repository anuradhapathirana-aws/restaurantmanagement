<?php

namespace App\Modules\Tables\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Http\Resources\OrderResource;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Actions\MergeTables;
use App\Modules\Tables\Actions\MoveItems;
use App\Modules\Tables\Actions\MoveOrderToTable;
use App\Modules\Tables\Actions\ReleaseTable;
use App\Modules\Tables\Actions\SeatTable;
use App\Modules\Tables\Actions\SeparateTables;
use App\Modules\Tables\Http\Requests\FloorRequest;
use App\Modules\Tables\Http\Requests\MergeTablesRequest;
use App\Modules\Tables\Http\Requests\MoveItemsRequest;
use App\Modules\Tables\Http\Requests\MoveTableRequest;
use App\Modules\Tables\Models\DiningTable;
use Illuminate\Http\JsonResponse;

/**
 * The floor plan's writes (spec §6). Each takes an Idempotency-Key, so a retry returns the first
 * answer, and only works on this terminal's outlet. The answers carry what the toasts say.
 */
final class FloorActionsController
{
    /** POST /api/tables/{table}/seat: "Table T4 opened: … Order A-0120." */
    public function seat(FloorRequest $request, DiningTable $table, SeatTable $seat): JsonResponse
    {
        $order = $seat->handle($this->sameOutlet($request, $table), CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => OrderResource::make($order)->toArray($request)], 201);
    }

    /** POST /api/orders/{order}/move-table: "Order A-0119 moved from T2 to T4." */
    public function moveTable(MoveTableRequest $request, Order $order, MoveOrderToTable $move): JsonResponse
    {
        $to = $this->table($request, $request->string('table_id')->value());
        $result = $move->handle($this->sameOutletOrder($request, $order), $to, CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => ['order' => OrderResource::make($result['order'])->toArray($request), 'from' => $result['from'], 'to' => $to->code]]);
    }

    /** POST /api/tables/merge: "Tables T7 + T8 merged. One bill: LKR x." */
    public function merge(MergeTablesRequest $request, MergeTables $merge): JsonResponse
    {
        /** @var list<string> $ids */
        $ids = $request->validated('table_ids');
        $order = $merge->handle($ids, CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => OrderResource::make($order)->toArray($request)]);
    }

    /** POST /api/orders/{order}/move-items: "3 items moved from T2 to T4." */
    public function moveItems(MoveItemsRequest $request, Order $order, MoveItems $move): JsonResponse
    {
        $to = $this->table($request, $request->string('table_id')->value());
        /** @var list<array{line_id: string, quantity: int}> $moves */
        $moves = $request->validated('moves');
        $result = $move->handle(
            $this->sameOutletOrder($request, $order),
            collect($moves)->mapWithKeys(fn (array $m): array => [$m['line_id'] => (int) $m['quantity']])->all(),
            $to,
            CurrentTerminal::of($request),
            CurrentStaff::user($request),
        );

        return response()->json(['data' => [
            'count' => $result['count'],
            'from' => $result['from_tables'],
            'to' => $result['to_table'],
            'from_order' => OrderResource::make($result['from'])->toArray($request),
            'to_order' => OrderResource::make($result['to'])->toArray($request),
        ]]);
    }

    /** POST /api/orders/{order}/separate-tables: "T8 free again. All items stay on T7." */
    public function separate(FloorRequest $request, Order $order, SeparateTables $separate): JsonResponse
    {
        $result = $separate->handle($this->sameOutletOrder($request, $order), CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => $result]);
    }

    /** POST /api/orders/{order}/release: "Table T4 released." (+ " RS-0012 is reserved again with its advance.") */
    public function release(FloorRequest $request, Order $order, ReleaseTable $release): JsonResponse
    {
        $result = $release->handle($this->sameOutletOrder($request, $order), CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => ['tables' => $result['tables'], 'reservation' => $result['reservation']]]);
    }

    private function sameOutlet(FloorRequest $request, DiningTable $table): DiningTable
    {
        abort_unless($table->outlet_id === CurrentTerminal::of($request)->outlet_id, 404);

        return $table;
    }

    private function sameOutletOrder(FloorRequest $request, Order $order): Order
    {
        abort_unless($order->outlet_id === CurrentTerminal::of($request)->outlet_id, 404);

        return $order;
    }

    private function table(FloorRequest $request, string $id): DiningTable
    {
        $table = DiningTable::query()->whereKey($id)->first();
        abort_if($table === null, 404);

        return $this->sameOutlet($request, $table);
    }
}
