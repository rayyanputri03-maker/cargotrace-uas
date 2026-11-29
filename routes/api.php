<?php

use App\Http\Controllers\Api\CargoApiController;
use Illuminate\Support\Facades\Route;

// Authentication
Route::post('/register', [CargoApiController::class, 'register']);
Route::post('/login', [CargoApiController::class, 'login']);

Route::group([], function () {
    Route::post('/logout', [CargoApiController::class, 'logout']);
    Route::get('/user', [CargoApiController::class, 'me']);

    // Read shipments & tracking
    Route::get('/shipments', [CargoApiController::class, 'indexShipments']);
    Route::get('/shipments/{id}', [CargoApiController::class, 'showShipment']);
    Route::get('/shipments/{id}/weather', [CargoApiController::class, 'getShipmentWeather']);
    Route::get('/shipments/{id}/tracking', [CargoApiController::class, 'getTracking']);
    Route::get('/shipments/{id}/exceptions', [CargoApiController::class, 'indexExceptions']);

    // Read carriers & locations
    Route::get('/carriers', [CargoApiController::class, 'indexCarriers']);
    Route::get('/locations', [CargoApiController::class, 'indexLocations']);

    // Operator & Admin mutations
    Route::post('/shipments', [CargoApiController::class, 'storeShipment']);
    Route::match(['put', 'patch'], '/shipments/{id}', [CargoApiController::class, 'updateShipment']);
    Route::post('/shipments/{id}/tracking', [CargoApiController::class, 'storeTracking']);
    Route::post('/shipments/{id}/exceptions', [CargoApiController::class, 'storeException']);
    Route::patch('/exceptions/{id}', [CargoApiController::class, 'updateException']);

    // Admin master data / delete
    Route::delete('/shipments/{id}', [CargoApiController::class, 'destroyShipment']);
    Route::post('/carriers', [CargoApiController::class, 'storeCarrier']);
    Route::post('/locations', [CargoApiController::class, 'storeLocation']);
});