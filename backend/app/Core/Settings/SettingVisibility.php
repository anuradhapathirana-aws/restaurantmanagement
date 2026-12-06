<?php

namespace App\Core\Settings;

enum SettingVisibility: string
{
    /** Sent to terminals in GET /api/terminal/config. */
    case Pos = 'pos';

    /** Never leaves the server. */
    case Admin = 'admin';
}
