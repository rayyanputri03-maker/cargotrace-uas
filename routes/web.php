<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ShipmentController;
use App\Models\Shipment;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/dashboard');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::post('/dashboard/shipments', [DashboardController::class, 'store']);
    Route::patch('/dashboard/shipments/{id}/status', [DashboardController::class, 'updateStatus']);

    Route::post('/dashboard/exceptions', [DashboardController::class, 'storeException']);
    Route::patch('/dashboard/exceptions/{id}', [DashboardController::class, 'updateException']);

    Route::get('/track/{trackingNumber}', [ShipmentController::class, 'track']);

    Route::get('/tracking-view', function () {
        $latest = Shipment::orderByDesc('id')->first();
        $trackingNumber = $latest ? $latest->shipment_number : 'TRC-2026-001';
        return redirect("/tracking-view/{$trackingNumber}");
    });

    Route::get('/tracking-view/{trackingNumber}', function ($trackingNumber) {
        $allShipments = Shipment::orderByDesc('id')->get(['id', 'shipment_number', 'cargo_type']);
        return view('tracking', compact('trackingNumber', 'allShipments'));
    });
});