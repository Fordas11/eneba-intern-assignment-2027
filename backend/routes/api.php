<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FilterController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SearchController;
use Illuminate\Support\Facades\Route;

// Everything in this file is automatically prefixed with /api.

// --- Public ---
Route::get('/health', HealthController::class);

Route::get('/home/layout', [HomeController::class, 'layout']);
Route::get('/home/blocks/{block}', [HomeController::class, 'block']);
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product:slug}', [ProductController::class, 'show']);
Route::get('/filters', FilterController::class);
Route::get('/search/suggest', [SearchController::class, 'suggest']);

// Rate-limited: at most 10 attempts per minute per IP, to slow down password guessing.
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
});

// --- Signed-in users only ---
// `auth:sanctum` answers 401 JSON when the Bearer token is missing, wrong or expired.
// Every route that touches orders or accounts goes inside this group.
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::post('/orders/{order}/pay', [OrderController::class, 'pay']);
    Route::post('/orders/{order}/items/{item}/reveal', [OrderController::class, 'reveal']);
});
