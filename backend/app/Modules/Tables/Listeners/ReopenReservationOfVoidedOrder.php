<?php

namespace App\Modules\Tables\Listeners;

use App\Modules\Orders\Events\OrderVoided;
use App\Modules\Tables\Actions\ReopenReservation;

/** A seated reservation's order was voided (spec §8): the booking is Reserved again with its advance. */
final class ReopenReservationOfVoidedOrder
{
    public function __construct(private readonly ReopenReservation $reopen) {}

    public function handle(OrderVoided $event): void
    {
        $this->reopen->handle($event->order);
    }
}
