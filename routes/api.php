<?php

use App\Http\Controllers\Api\{AuthController, MenuController, ProductController, RoleController, SyncController, UserController};
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'loginStaff'])->middleware('throttle:5,1');
Route::post('/login/admin', [AuthController::class, 'loginAdmin'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', EnsureActiveUser::class])->group(function () {
    Route::get('/users', [UserController::class, 'index'])->middleware('can:users.manage');
    Route::post('/users', [UserController::class, 'store'])->middleware('can:users.manage');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('can:users.manage');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('can:users.manage');
    Route::get('/roles', [RoleController::class, 'index'])->middleware('can:users.manage');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('can:users.manage');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('can:users.manage');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('can:users.manage');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/profile/avatar', [AuthController::class, 'avatar']);
    Route::post('/profile', [AuthController::class, 'updateProfile']);
    Route::put('/profile/password', [AuthController::class, 'updatePassword']);

    Route::get('/sync/dashboard', [\App\Http\Controllers\Api\DashboardController::class, 'index'])->middleware('can:dashboard.view');

    Route::put('/sync/menu-order', [MenuController::class, 'reorder'])->middleware('can:menus.manage');
    Route::post('/sync/menu-image', [MenuController::class, 'uploadImage'])->middleware('can:menus.manage');

    Route::controller(ProductController::class)->prefix('sync/menus')->group(function () {
        Route::get('/', 'index');
        Route::put('/{id}', 'save')->middleware('can:menus.manage');
        Route::delete('/{id}', 'destroy')->middleware('can:menus.manage');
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
