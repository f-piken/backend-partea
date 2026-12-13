<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\OutletController;

// ==========================================
// CATEGORY API
// ==========================================

Route::apiResource('categories', CategoryController::class);

// ==========================================
// OUTLET API
// ==========================================

Route::apiResource('outlets', OutletController::class);

Route::apiResource(
    'products',
    ProductController::class
);

Route::middleware('auth:sanctum')->group(function () {

    // Data Produk

});
