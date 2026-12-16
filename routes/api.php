<?php

use App\Http\Controllers\Api\{AuthController, MenuController, SyncController};
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/sync/dashboard', [\App\Http\Controllers\Api\DashboardController::class, 'index'])->middleware('can:dashboard.view');

    Route::put('/sync/menu-order', [MenuController::class, 'reorder'])->middleware('can:menus.manage');

    Route::controller(MenuController::class)->prefix('sync/menus')->group(function () {
        Route::get('/', 'index');
        Route::put('/{id}', 'save')->middleware('can:menus.manage');
        Route::delete('/{id}', 'destroy')->middleware('can:menus.manage');
    });

    Route::middleware('can:users.manage')->prefix('sync')->group(function () {
        Route::get('/users', [\App\Http\Controllers\Api\UserController::class, 'index']);
        Route::get('/roles', [\App\Http\Controllers\Api\UserController::class, 'roles']);
        Route::put('/users/{id}', [\App\Http\Controllers\Api\UserController::class, 'save']);
        Route::delete('/users/{id}', [\App\Http\Controllers\Api\UserController::class, 'destroy']);
    });

    Route::controller(SyncController::class)
        ->prefix('sync/{resource}')
        ->where(['resource' => 'categories|units|outlets|expenses|inventory|transactions'])
        ->group(function () {
            Route::get('/', 'index');
            Route::put('/{id}', 'save');
            Route::delete('/{id}', 'destroy');
        });
});
