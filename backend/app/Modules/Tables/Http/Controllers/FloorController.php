<?php

namespace App\Modules\Tables\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use App\Modules\Tables\Models\OrderTable;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Support\Reservations;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/tables: the floor plan (spec §6). The outlet's sections and tables in floor order,
 * each busy table with its order: number, guests, when it opened, the total and the tables
 * it is merged with; each table today's booking, if any (F8). Six queries, whatever the size of the floor.
 */
final class FloorController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(CurrentStaff::user($request)->can('pos.use'), 403);
        $outletId = CurrentTerminal::of($request)->outlet_id;

        $sections = FloorSection::query()->where('outlet_id', $outletId)->where('is_active', true)
            ->orderBy('sort')->orderBy('name')->get();
        $tables = DiningTable::query()->whereIn('floor_section_id', $sections->modelKeys())->where('is_active', true)
            ->orderBy('sort')->orderBy('code')->get();
        $seated = OrderTable::query()->whereIn('dining_table_id', $tables->modelKeys())->whereNull('released_at')->get();
        $orders = Order::query()->whereKey($seated->pluck('order_id')->unique()->values())
            ->whereIn('status', [OrderStatus::Open, OrderStatus::BillPrinted])->get()->keyBy('id');

        $reserved = Reservations::today($tables->modelKeys());
        (new EloquentCollection($reserved->unique('id')->values()->all()))->load('advance');

        $codeOf = $tables->pluck('code', 'id');
        $tablesOf = $seated->groupBy('order_id')->map(fn ($rows) => $rows->pluck('dining_table_id')
            ->sortBy(fn (string $id): int => (int) $tables->search(fn (DiningTable $t): bool => $t->getKey() === $id))->values());
        $orderAt = $seated->pluck('order_id', 'dining_table_id');

        $summary = function (?string $orderId) use ($orders, $tablesOf, $codeOf): ?array {
            $order = $orderId === null ? null : $orders->get($orderId);
            if ($order === null) {
                return null;
            }

            return [
                'id' => $order->getKey(),
                'number' => $order->number,
                'status' => $order->status->value,
                'guests' => $order->guests,
                'opened_at' => $order->created_at?->toIso8601String(),
                'total' => $order->total,
                'tables' => $tablesOf->get($order->getKey(), collect())->map(fn (string $id): string => (string) $codeOf->get($id))->values()->all(),
            ];
        };

        /* Today's booking on the table ("19:30, Perera" / "4 guests, advance 5,000"); the tile shows Reserved while nobody sits there. */
        $booking = fn (?TableReservation $r): ?array => $r === null ? null : [
            'id' => $r->getKey(),
            'number' => $r->number,
            'time' => $r->reserved_for->timezone((string) config('app.timezone'))->format('H:i'),
            'name' => $r->guest_name,
            'guests' => $r->guests,
            'advance' => $r->advance?->amount,
        ];

        return response()->json(['data' => [
            'sections' => $sections->map(fn (FloorSection $s): array => [
                'id' => $s->getKey(),
                'name' => $s->name,
                'tables' => $tables->where('floor_section_id', $s->getKey())->map(fn (DiningTable $t): array => [
                    'id' => $t->getKey(),
                    'code' => $t->code,
                    'seats' => $t->seats,
                    'shape' => $t->shape->value,
                    'status' => $t->status->value,
                    'order' => $summary($orderAt->get($t->getKey())),
                    'reserved' => $booking($reserved->get($t->getKey())),
                ])->values()->all(),
            ])->values()->all(),
        ]]);
    }
}
