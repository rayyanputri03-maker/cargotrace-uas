<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ShipmentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/dashboard');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/notifications/read-all', [DashboardController::class, 'markAllNotificationsRead']);
    Route::post('/dashboard/notifications/{id}/read', [DashboardController::class, 'markNotificationRead']);

    Route::get('/track/{trackingNumber}', [ShipmentController::class, 'track']);
    Route::get('/tracking-view', [ShipmentController::class, 'trackView']);
    Route::get('/tracking-view/{trackingNumber}', [ShipmentController::class, 'trackView']);

    // Operator & Admin operational routes
    Route::middleware('cargo.role:admin,operator')->group(function () {
        Route::post('/dashboard/shipments', [DashboardController::class, 'store']);
        Route::patch('/dashboard/shipments/{id}/status', [DashboardController::class, 'updateStatus']);
        Route::post('/dashboard/exceptions', [DashboardController::class, 'storeException']);
        Route::patch('/dashboard/exceptions/{id}', [DashboardController::class, 'updateException']);
    });

    // Admin configuration & user management routes
    Route::middleware('cargo.role:admin')->group(function () {
        Route::post('/dashboard/carriers', [DashboardController::class, 'storeCarrier']);
        Route::post('/dashboard/locations', [DashboardController::class, 'storeLocation']);
        Route::post('/dashboard/users', [DashboardController::class, 'storeUser']);
    });
});
