<?php

namespace App\Modules\Billing\Enums;

/** X: a reading mid-shift (the shift stays open). Z: the end-of-shift report, numbered Z-0042 (spec §11). */
enum ShiftReportKind: string
{
    case X = 'X';
    case Z = 'Z';
}
