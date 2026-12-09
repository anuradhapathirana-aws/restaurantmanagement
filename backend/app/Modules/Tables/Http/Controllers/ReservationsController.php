<?php

namespace App\Modules\Tables\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Billing\Events\AdvancePrintRequested;
use App\Modules\Billing\Support\AdvancePaper;
use App\Modules\Orders\Http\Resources\OrderResource;
use App\Modules\Tables\Actions\BookReservation;
use App\Modules\Tables\Actions\CancelReservation;
use App\Modules\Tables\Actions\ChangeReservationTables;
use App\Modules\Tables\Actions\GiveReservedTableToWalkIn;
use App\Modules\Tables\Actions\MarkReservationNoShow;
use App\Modules\Tables\Actions\SeatReservation;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Http\Requests\BookReservationRequest;
use App\Modules\Tables\Http\Requests\CancelReservationRequest;
use App\Modules\Tables\Http\Requests\ChangeReservationTablesRequest;
use App\Modules\Tables\Http\Requests\ManageReservationRequest;
use App\Modules\Tables\Http\Requests\ReservationRequest;
use App\Modules\Tables\Http\Requests\WalkInRequest;
use App\Modules\Tables\Http\Resources\ReservationResource;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\TableReservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Table reservations with an advance (spec §8). Thin: the Actions hold the rules. */
final class ReservationsController
{
    /** GET /api/reservations: booked reservations from today on, soonest first (Open orders → Reservations). */
    public function index(Request $request): JsonResponse
    {
        abort_unless(CurrentStaff::user($request)->can('pos.use'), 403);

        $reservations = TableReservation::query()
            ->where('outlet_id', CurrentTerminal::of($request)->outlet_id)
            ->where('status', ReservationStatus::Booked)
            ->where('reserved_for', '>=', CarbonImmutable::now()->startOfDay())
            ->orderBy('reserved_for')->orderBy('number')
            ->with(ReservationResource::RELATIONS)->get();

        return response()->json(['data' => ReservationResource::collection($reservations)->toArray($request)]);
    }

    /** POST /api/reservations: "Advance of LKR 4,000 taken. RS-0012 is under Open orders." */
    public function store(BookReservationRequest $request, BookReservation $book, AdvancePaper $paper): JsonResponse
    {
        /** @var array{name?: string|null, phone?: string|null, save_guest?: bool|null, date: string, time: string, guests: int, table_ids?: list<string>|null, note?: string|null, advance?: string|int|float|null, method: string} $data */
        $data = $request->validated();
        $result = $book->handle(CurrentTerminal::of($request), CurrentStaff::user($request), $data);

        return response()->json(['data' => [
            'reservation' => $this->show($request, $result['reservation']),
            'paper' => $paper->for($result['advance']),
        ]], 201);
    }

    /** POST /api/reservations/{reservation}/seat: "Perera seated at P1. Advance LKR 5,000 is on the bill." */
    public function seat(ReservationRequest $request, TableReservation $reservation, SeatReservation $seat): JsonResponse
    {
        $order = $seat->handle($reservation, CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => OrderResource::make($order)->toArray($request)], 201);
    }

    /** POST /api/reservations/{reservation}/walk-in: "RS-0012 (Perera) needs a new table. Set it from Open orders." */
    public function walkIn(WalkInRequest $request, TableReservation $reservation, GiveReservedTableToWalkIn $walkIn): JsonResponse
    {
        $terminal = CurrentTerminal::of($request);
        $table = DiningTable::query()->where('outlet_id', $terminal->outlet_id)->whereKey($request->string('table_id')->value())->first();
        abort_if($table === null, 404);
        $order = $walkIn->handle($reservation, $table, $terminal, CurrentStaff::user($request));

        return response()->json(['data' => [
            'order' => OrderResource::make($order)->toArray($request),
            'reservation' => $this->show($request, $reservation->refresh()),
        ]], 201);
    }

    /** POST /api/reservations/{reservation}/no-show */
    public function noShow(ManageReservationRequest $request, TableReservation $reservation, MarkReservationNoShow $noShow): JsonResponse
    {
        $done = $noShow->handle($reservation, CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => $this->show($request, $done)]);
    }

    /** POST /api/reservations/{reservation}/cancel: Keep advance, or Refund (approved by a manager). */
    public function cancel(CancelReservationRequest $request, TableReservation $reservation, CancelReservation $cancel): JsonResponse
    {
        $result = $cancel->handle($reservation, CurrentTerminal::of($request), CurrentStaff::user($request), $request->boolean('refund'), $request->input('approval_id'));

        return response()->json(['data' => [
            'reservation' => $this->show($request, $result['reservation']),
            'approved_by' => $result['approval']?->approvedBy->shortName(),
        ]]);
    }

    /** PUT /api/reservations/{reservation}/tables: "RS-0012 is now at T5 + T6." */
    public function tables(ChangeReservationTablesRequest $request, TableReservation $reservation, ChangeReservationTables $change): JsonResponse
    {
        /** @var list<string> $ids */
        $ids = $request->validated('table_ids');
        $done = $change->handle($reservation, $ids, CurrentTerminal::of($request), CurrentStaff::user($request));

        return response()->json(['data' => $this->show($request, $done)]);
    }

    /** POST /api/reservations/{reservation}/advance-receipt: reprints the advance receipt; the slip for the dialog. */
    public function receipt(ReservationRequest $request, TableReservation $reservation, AdvancePaper $paper): JsonResponse
    {
        $terminal = CurrentTerminal::of($request);
        abort_unless($reservation->outlet_id === $terminal->outlet_id, 404);
        $advance = $reservation->advance()->firstOrFail();
        AdvancePrintRequested::dispatch($advance->getKey(), $terminal->getKey(), CurrentStaff::user($request)->getKey(), true, false);

        return response()->json(['data' => ['paper' => $paper->for($advance)]]);
    }

    /** @return array<string, mixed> */
    private function show(Request $request, TableReservation $reservation): array
    {
        return ReservationResource::make($reservation->load(ReservationResource::RELATIONS))->toArray($request);
    }
}
