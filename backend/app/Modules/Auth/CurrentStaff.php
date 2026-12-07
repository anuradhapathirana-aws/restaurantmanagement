<?php

namespace App\Modules\Auth;

use App\Models\User;
use App\Modules\Auth\Models\StaffSession;
use Illuminate\Http\Request;

/**
 * The person signed in on the terminal that sent this request, set by the `staff`
 * middleware. The request's authenticated "user" is the terminal (device token).
 */
final class CurrentStaff
{
    public const ATTRIBUTE = 'pos.staff_session';

    public static function session(Request $request): StaffSession
    {
        $session = $request->attributes->get(self::ATTRIBUTE);

        return $session instanceof StaffSession ? $session : abort(401, 'Sign in again.');
    }

    public static function user(Request $request): User
    {
        return self::session($request)->user;
    }
}
