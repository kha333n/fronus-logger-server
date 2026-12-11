<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\IngestController;
use App\Http\Controllers\Api\PushTokenController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StatsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // ESP32 logger: device token with the "readings:write" ability (php artisan fronus:token).
    Route::post('readings', IngestController::class)
        ->middleware(['auth:sanctum', 'abilities:readings:write']);

    // Android app: username/password login returns a token with "read" and "write" abilities.
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'abilities:read'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::get('devices', [DeviceController::class, 'index']);
        Route::get('devices/{device:name}', [DeviceController::class, 'show']);
        Route::get('devices/{device:name}/readings', [DeviceController::class, 'readings']);
        Route::get('devices/{device:name}/summaries', [DeviceController::class, 'summaries']);
        Route::get('devices/{device:name}/stats', StatsController::class);
        Route::get('devices/{device:name}/alerts', AlertController::class);
        Route::get('devices/{device:name}/settings', [SettingsController::class, 'show']);
        Route::put('devices/{device:name}/settings', [SettingsController::class, 'update'])->middleware('abilities:write');
        Route::post('push-token', [PushTokenController::class, 'store']);
        Route::delete('push-token', [PushTokenController::class, 'destroy']);
    });
});
