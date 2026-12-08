<?php

namespace App\Modules\Kds\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Kds\Events\TicketAdvanced;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Enums\TicketStatus;
use App\Modules\Kitchen\Models\KitchenTicket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The ticket card's one button (spec §5, prototype kds-next): Start preparing → Mark ready →
 * Served; a void ticket's Acknowledge. The screen says which step it saw, so a tap on a card
 * another screen already moved is refused instead of skipping a step.
 */
final class AdvanceTicket
{
    public const STALE = 'This ticket was already moved on another screen.';

    public function handle(KitchenTicket $ticket, TicketStatus $seen, Terminal $terminal, ?User $by): KitchenTicket
    {
        return DB::transaction(function () use ($ticket, $seen, $terminal, $by): KitchenTicket {
            /** @var KitchenTicket $locked */
            $locked = KitchenTicket::query()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== $seen || ! $locked->status->isOpen()) {
                throw ValidationException::withMessages(['status' => self::STALE]);
            }

            $next = self::next($locked);
            $stamp = match ($next) {
                TicketStatus::Preparing => 'started_at',
                TicketStatus::Ready => 'ready_at',
                default => 'served_at',
            };
            $locked->forceFill(['status' => $next, $stamp => now()])->save();

            activity('kitchen')->performedOn($locked)->causedBy($by)->event('ticket_advanced')
                ->withProperties(['from' => $seen->value, 'to' => $next->value, 'terminal' => $terminal->code])
                ->log("{$locked->number} {$next->getLabel()}");

            TicketAdvanced::dispatch($locked->outlet_id, $locked->getKey(), $next->value);

            return $locked;
        });
    }

    /** new → preparing → ready → served; a void goes straight to acknowledged. */
    public static function next(KitchenTicket $ticket): TicketStatus
    {
        if ($ticket->kind === TicketKind::Void) {
            return TicketStatus::Acknowledged;
        }

        return match ($ticket->status) {
            TicketStatus::New => TicketStatus::Preparing,
            TicketStatus::Preparing => TicketStatus::Ready,
            default => TicketStatus::Served,
        };
    }
}
