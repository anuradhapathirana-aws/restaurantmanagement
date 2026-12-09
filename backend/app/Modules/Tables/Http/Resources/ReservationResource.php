<?php

namespace App\Modules\Tables\Http\Resources;

use App\Modules\Billing\Models\Advance;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\ReservationTable;
use App\Modules\Tables\Models\TableReservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A reservation for the POS (spec §8): Open orders → Reservations, the reserved tile, the
 * reservation dialog. Load it with ReservationResource::RELATIONS.
 *
 * @property TableReservation $resource
 */
final class ReservationResource extends JsonResource
{
    public const RELATIONS = ['holds.table.section', 'advance.method', 'bookedBy'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;
        $at = $r->reserved_for->timezone((string) config('app.timezone'));
        $advance = $r->advance;
        $tables = $r->holds->whereNull('released_at')->map(fn (ReservationTable $h): DiningTable => $h->table)
            ->sortBy(fn (DiningTable $t): string => sprintf('%06d|%06d|%s', $t->section->sort + 500000, $t->sort + 500000, $t->code))->values();

        return [
            'id' => $r->getKey(),
            'number' => $r->number,
            'status' => $r->status->value,
            'date' => $at->format('Y-m-d'),
            'time' => $at->format('H:i'),
            'guests' => $r->guests,
            'name' => $r->guest_name,
            'phone' => $r->guest_phone,
            'guest_privacy' => $r->guest_privacy->value,
            'note' => $r->note,
            'tables' => $tables->map(fn (DiningTable $t): array => [
                'id' => $t->getKey(),
                'code' => $t->code,
                'seats' => $t->seats,
                'shape' => $t->shape->value,
            ])->all(),
            'advance' => $advance instanceof Advance ? [
                'id' => $advance->getKey(),
                'number' => $advance->number,
                'amount' => $advance->amount,
                'method' => $advance->method->code,
                'method_name' => $advance->method->name,
                'status' => $advance->status->value,
            ] : null,
            'booked_by' => $r->bookedBy->shortName(),
            'booked_at' => $r->created_at->toIso8601String(),
            'seated_order_id' => $r->seated_order_id,
        ];
    }
}
