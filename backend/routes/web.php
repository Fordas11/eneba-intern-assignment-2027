<?php

use Illuminate\Support\Facades\Route;

// This app is an API only; the root just says what it is and where to look.
Route::get('/', fn () => response()->json([
    'name' => 'KeyBazaar API',
    'health' => '/api/health',
]));
