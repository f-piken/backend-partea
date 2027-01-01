<?php

use App\Http\Controllers\Api\{AuthController, MenuController, ProductController, RoleController, SyncController, UserController};
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:5,1', \App\Http\Middleware\LogActivity::class]);
// Alamat lama, dipertahankan agar aplikasi/PWA versi lama tetap bisa login.
Route::post('/login/admin', [AuthController::class, 'login'])->middleware(['throttle:5,1', \App\Http\Middleware\LogActivity::class]);

// Halaman customer (tanpa login).
Route::prefix('public')->group(function () {
    // Akun customer. Tokennya terpisah dari token staf (Sanctum).
    Route::prefix('customer')->controller(\App\Http\Controllers\Api\CustomerAccountController::class)->group(function () {
        Route::post('/register', 'register')->middleware('throttle:5,1,customer-register');
        Route::post('/login', 'login')->middleware('throttle:8,1,customer-login');
        Route::middleware('throttle:60,1,customer-account')->group(function () {
            Route::post('/orders/{code}/cancel', 'cancel');
            Route::get('/avatar', 'avatar');
            Route::post('/avatar', 'updateAvatar');
            Route::delete('/avatar', 'deleteAvatar');
            Route::get('/me', 'me');
            Route::put('/me', 'update');
            Route::post('/logout', 'logout');
        });
    });
    Route::get('/menu', [\App\Http\Controllers\Api\PublicOrderController::class, 'menu'])->middleware('throttle:60,1,public-menu');
    Route::post('/orders', [\App\Http\Controllers\Api\PublicOrderController::class, 'store'])->middleware('throttle:10,1,public-order');
    Route::get('/orders/{code}', [\App\Http\Controllers\Api\PublicPaymentController::class, 'status'])->middleware('throttle:30,1,public-status');
    Route::post('/orders/{code}/pay', [\App\Http\Controllers\Api\PublicPaymentController::class, 'pay'])->middleware('throttle:5,1,public-pay');
    Route::post('/midtrans/callback', [\App\Http\Controllers\Api\PublicPaymentController::class, 'callback'])->middleware('throttle:120,1,midtrans-callback');
});

Route::middleware(['auth:sanctum', EnsureActiveUser::class, \App\Http\Middleware\LogActivity::class])->group(function () {
    Route::get('/staff-cups', [\App\Http\Controllers\Api\StaffCupController::class, 'index'])->middleware('can:kasir.staff_consumption');

    // Menu Pesanan (pesanan dari halaman customer).
    Route::controller(\App\Http\Controllers\Api\OnlineOrderController::class)->prefix('orders')->group(function () {
        Route::get('/', 'index')->middleware('can:orders.view');
        Route::get('/outlets', 'outlets')->middleware('can:orders.view');
        Route::put('/outlets/{id}', 'updateOutlet')->middleware('can:orders.manage')->whereNumber('id');
        Route::put('/{id}/status', 'updateStatus')->middleware('can:orders.manage')->whereNumber('id');
        Route::post('/{id}/refund', 'refund')->middleware('can:orders.refund')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->middleware('can:orders.delete')->whereNumber('id');
        Route::post('/{id}/sync-payment', 'syncPayment')->middleware('can:orders.manage')->whereNumber('id');
    });

    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{user}', [UserController::class, 'update']);
    Route::delete('/users/{user}', [UserController::class, 'destroy']);
    Route::get('/roles', [RoleController::class, 'index']);
    Route::post('/roles', [RoleController::class, 'store']);
    Route::put('/roles/{role}', [RoleController::class, 'update']);
    Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
    Route::post('/payment-proofs', [\App\Http\Controllers\Api\PaymentProofController::class, 'store']);
    Route::get('/payment-proofs/{transactionId}', [\App\Http\Controllers\Api\PaymentProofController::class, 'show']);
    Route::get('/qris', [\App\Http\Controllers\Api\QrisController::class, 'show']);
    Route::get('/qris/outlets', [\App\Http\Controllers\Api\QrisController::class, 'index']);
    Route::post('/qris', [\App\Http\Controllers\Api\QrisController::class, 'store'])->middleware('can:qris.manage');
    Route::get('/activity-logs', [\App\Http\Controllers\Api\ActivityLogController::class, 'index'])->middleware('can:logs.view');
    Route::post('/activity', [\App\Http\Controllers\Api\ActivityLogController::class, 'visit']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/profile/avatar', [AuthController::class, 'avatar']);
    Route::post('/profile', [AuthController::class, 'updateProfile']);
    Route::put('/profile/password', [AuthController::class, 'updatePassword']);

    Route::get('/sync/dashboard', [\App\Http\Controllers\Api\DashboardController::class, 'index'])->middleware('can:dashboard.view');

    Route::put('/sync/menu-order', [MenuController::class, 'reorder']);
    Route::put('/sync/inventory-order', [SyncController::class, 'reorderInventory']);
    Route::post('/sync/menu-image', [MenuController::class, 'uploadImage']);

    Route::controller(ProductController::class)->prefix('sync/menus')->group(function () {
        Route::get('/', 'index');
        Route::put('/bulk-outlets', 'bulkUpdateOutlets');
        Route::put('/{id}/status', 'updateStatus');
        Route::put('/{id}', 'save');
        Route::delete('/{id}', 'destroy');
    });

    Route::post('/sync/transactions/{id}/cancel', [SyncController::class, 'cancel']);
    Route::put('/sync/transactions/{id}/edit', [SyncController::class, 'edit']);
    Route::post('/sync/expenses/{id}/cancel', [SyncController::class, 'cancelExpense']);

    Route::controller(SyncController::class)
        ->prefix('sync/{resource}')
        ->where(['resource' => 'categories|units|outlets|expenses|inventory|stock-adjustments|transactions'])
        ->group(function () {
            Route::get('/', 'index');
            Route::put('/{id}', 'save');
            Route::delete('/{id}', 'destroy');
        });
});
