<?php

namespace App\Modules\Kds\Http\Controllers;

use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Kds\Actions\AdvanceTicket;
use App\Modules\Kds\Http\Resources\KdsTicketResource;
use App\Modules\Kitchen\Enums\TicketStatus;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Kitchen\Support\TicketPaper;
use App\Modules\Menu\Models\Station;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The kitchen and bar display (spec §5): the outlet's open tickets, and the card's button. */
final class KdsTicketsController
{
    /** GET /api/kds/tickets: every station's open tickets (the switch counts both), oldest first. */
    public function index(Request $request): JsonResponse
    {
        $outletId = CurrentTerminal::of($request)->outlet_id;

        $stations = Station::query()->where('outlet_id', $outletId)->where('is_active', true)->where('has_display', true)
            ->with('printer')->orderBy('sort')->get();

        $tickets = KitchenTicket::query()->where('outlet_id', $outletId)
            ->whereIn('status', [TicketStatus::New, TicketStatus::Preparing, TicketStatus::Ready])
            ->whereIn('station_id', $stations->modelKeys())
            ->with(TicketPaper::RELATIONS)->inSendOrder()->get();

        return response()->json(['data' => [
            'stations' => $stations->map(fn (Station $s): array => [
                'id' => $s->getKey(),
                'code' => $s->code,
                'name' => $s->name,
                'printer' => $s->printer === null ? null : ['name' => $s->printer->name, 'address' => $s->printer->address()],
            ])->values()->all(),
            'tickets' => KdsTicketResource::collection($tickets)->resolve($request),
        ]]);
    }

    /** POST /api/kds/tickets/{ticket}/advance (Idempotency-Key), with the step the screen showed. */
    public function advance(Request $request, KitchenTicket $ticket, AdvanceTicket $advance): JsonResponse
    {
        $terminal = CurrentTerminal::of($request);
        abort_unless($ticket->outlet_id === $terminal->outlet_id, 404);

        $seen = $request->validate(['from' => ['required', Rule::enum(TicketStatus::class)]])['from'];
        $by = $request->attributes->has(CurrentStaff::ATTRIBUTE) ? CurrentStaff::user($request) : null;

        $moved = $advance->handle($ticket, TicketStatus::from($seen), $terminal, $by);
        $moved->load(TicketPaper::RELATIONS);

        return (new KdsTicketResource($moved))->response($request);
    }
}
