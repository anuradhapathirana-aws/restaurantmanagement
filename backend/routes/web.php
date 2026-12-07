<?php

use Illuminate\Support\Facades\Route;

/* The server's browser pages are the admin portal; the POS runs from pos-app. */
Route::redirect('/', '/admin');
