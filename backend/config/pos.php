<?php

/*
|--------------------------------------------------------------------------
| Restaurant POS - per-installation configuration
|--------------------------------------------------------------------------
|
| Every client runs their OWN installation (no multi-tenancy). Differences
| between clients are controlled here - never by forking the code.
|
*/

return [

    // Business details printed on receipts / KOT / BOT headers.
    'business' => [
        'name' => env('POS_BUSINESS_NAME', env('APP_NAME', 'Restaurant POS')),
        'currency' => env('POS_CURRENCY', 'LKR'),
    ],

    /*
    | Installation profile - set by the IT company at install (installer + licence),
    | never by the client's admin panel. See docs/installation-profile.md.
    | Edition is a label for the preset the installer used: hotel | restaurant | lite.
    */
    'edition' => env('POS_EDITION', 'hotel'),

    /*
    | Feature modules. A module's routes and service provider load only when it is
    | enabled here AND its folder exists in app/Modules/<Name>. Its migrations always
    | run, so switching a module on later needs no database work.
    | Core modules (Auth, Menu, Orders, Kitchen, Printing, Billing, Reports) are always on.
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

];
