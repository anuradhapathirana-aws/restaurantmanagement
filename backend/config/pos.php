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
    | Feature modules. A module is loaded by App\Core\Providers\ModuleServiceProvider
    | only when it is enabled here AND its folder exists in app/Modules/<Name>.
    | Core modules (Auth, Menu, Orders, Tables, Kitchen, Printing, Billing)
    | are always on.
    */
    'modules' => [
        'Rooms' => (bool) env('POS_MODULE_ROOMS', true),
        'Aggregators' => (bool) env('POS_MODULE_AGGREGATORS', false), // Uber Eats / PickMe
        'Kds' => (bool) env('POS_MODULE_KDS', true),                  // kitchen / bar screens
        'Inventory' => (bool) env('POS_MODULE_INVENTORY', false),
        'Loyalty' => (bool) env('POS_MODULE_LOYALTY', false),
        'Sync' => (bool) env('POS_MODULE_SYNC', false),               // optional client-owned cloud node
    ],

];
