<?php

/*
|--------------------------------------------------------------------------
| Restaurant POS - installation profile and technical limits
|--------------------------------------------------------------------------
|
| Every client runs their OWN installation (no multi-tenancy). Differences
| between clients are controlled here and by client settings - never by
| forking the code.
|
| This file holds the INSTALLATION PROFILE only (set by the IT company with
| the installer; docs/installation-profile.md). The hotel's own choices -
| business name, tax, rounding, receipts... - are client settings in the
| `settings` table (docs/configuration-plan.md). Never mix the two.
|
*/

return [

    /*
    | Edition is a label for the preset the installer used: hotel | restaurant | lite.
    | The module flags below are what the code checks.
    */
    'edition' => env('POS_EDITION', 'hotel'),

    /*
    | lan = one server plus terminals on the hotel network (default).
    | single_pc = server and POS on one Windows PC, USB printers, no other devices.
    */
    'install_type' => env('POS_INSTALL_TYPE', 'lan'),

    /*
    | Optional modules. A module runs only when its flag is on here AND the licence
    | includes it (App\Core\Licensing\Modules::enabled()). Its routes and service
    | provider load only then; its migrations always run, so switching it on later
    | needs no database work.
    | Core modules (Auth, Menu, Orders, Kitchen, Printing, Billing, Reports) are not
    | listed and are always on.
    */
    'modules' => [
        'Tables' => (bool) env('POS_MODULE_TABLES', true),            // floor plan, reservations, merge/split
        'Rooms' => (bool) env('POS_MODULE_ROOMS', true),
        'Aggregators' => (bool) env('POS_MODULE_AGGREGATORS', false), // Uber Eats / PickMe
        'Kds' => (bool) env('POS_MODULE_KDS', true),                  // kitchen / bar screens
        'Inventory' => (bool) env('POS_MODULE_INVENTORY', false),
        'Loyalty' => (bool) env('POS_MODULE_LOYALTY', false),
        'Sync' => (bool) env('POS_MODULE_SYNC', false),               // optional client-owned cloud node
    ],

    /*
    | Signed licence file (docs/installation-profile.md §3). Verified offline with the
    | IT company's Ed25519 PUBLIC key; the private key never leaves the IT company.
    | Without a valid licence the core keeps working and every optional module is off.
    | In the environments listed in allow_unlicensed_in, a MISSING licence file allows
    | every module, so development needs no licence. A present but invalid file is
    | always rejected.
    */
    'licence' => [
        'path' => env('POS_LICENCE_PATH', storage_path('app/licence.json')),
        'public_key' => env('POS_LICENCE_PUBLIC_KEY'), // base64; set by the installer (F22)
        'allow_unlicensed_in' => ['local', 'testing'],
    ],

    'terminals' => [
        'pairing_code_minutes' => 10,
        'last_seen_every_seconds' => 60,
    ],

    'auth' => [
        // A staff session (PIN sign-in on a terminal) ends after this long even without a
        // Lock, so a terminal left signed in overnight asks for the PIN again.
        'session_max_hours' => 16,
    ],

    'idempotency' => [
        // Long enough for a terminal outbox to replay after a long outage.
        'keep_hours' => 168,
        // A key still unfinished after this long belongs to a request whose worker died;
        // the device's retry then runs again instead of getting 409 until the key expires.
        'abandon_after_seconds' => 120,
    ],

];
