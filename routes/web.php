<?php

use Illuminate\Support\Facades\Route;

// API-only app: the Android app and the ESP32 logger use /api/v1/*.
Route::get('/', fn () => response()->json([
    'app' => config('app.name'),
    'api' => url('/api/v1'),
]));
