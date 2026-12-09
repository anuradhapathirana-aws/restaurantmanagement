<?php

namespace App\Modules\Tables\Http\Requests;

/** No-show: a booking change only cashiers and managers make (reservations.book). */
class ManageReservationRequest extends ReservationRequest
{
    protected string $permission = 'reservations.book';
}
