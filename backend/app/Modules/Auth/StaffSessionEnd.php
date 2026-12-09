<?php

namespace App\Modules\Auth;

/** Why a staff session ended. */
enum StaffSessionEnd: string
{
    case Lock = 'lock';
    case Replaced = 'replaced';
    case Expired = 'expired';
    case Admin = 'admin';
    /** Close shift signs everyone out of the terminal (spec §11, F11). */
    case ShiftClosed = 'shift_closed';
}
