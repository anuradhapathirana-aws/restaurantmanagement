<?php

namespace App\Core\Terminals;

use App\Core\Models\Terminal;
use Illuminate\Http\Request;

/**
 * The terminal whose device token signed this request. Sanctum tokens belong to
 * terminals or to users, so the authenticated "user" is checked, never assumed.
 */
final class CurrentTerminal
{
    public static function from(Request $request): ?Terminal
    {
        $authenticated = ($request->getUserResolver())();

        return $authenticated instanceof Terminal ? $authenticated : null;
    }

    public static function of(Request $request): Terminal
    {
        return self::from($request) ?? abort(401, 'This terminal is not connected. Pair it again in Admin → Terminals.');
    }
}
