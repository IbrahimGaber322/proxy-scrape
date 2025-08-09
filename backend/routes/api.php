<?php

use App\Http\Controllers\API\ProductController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Product API routes
Route::apiResource('products', ProductController::class);

// Additional scraping endpoint
Route::post('scrape', [ProductController::class, 'scrape']);
