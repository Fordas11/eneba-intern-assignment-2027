<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FilterController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SellerController;
use App\Http\Controllers\Api\SellerProfileController;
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
Route::get('/sellers/{seller}', SellerProfileController::class);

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
    Route::post('/orders/{order}/items/{item}/review', [ReviewController::class, 'store']);

    // Seller dashboard: buyers get 403 from the `seller` middleware (app/Http/Middleware/EnsureSeller.php).
    // {myOffer} is looked up among the signed-in seller's own offers only, so another seller's offer is a 404.
    // Route binding runs before request validation, so an invalid body can't reveal that the offer exists.
    // Bindings run before the `seller` middleware, so a buyer is turned away here too (403, same as the other seller routes).
    Route::bind('myOffer', function (string $id) {
        $seller = request()->user()?->seller;
        abort_if($seller === null, 403, 'Only seller accounts can use the seller dashboard.');

        return $seller->offers()->findOrFail((int) $id);
    });

    Route::middleware('seller')->prefix('seller')->group(function () {
        Route::get('/dashboard', [SellerController::class, 'dashboard']);
        Route::get('/products', [SellerController::class, 'products']);
        Route::post('/offers', [SellerController::class, 'storeOffer']);
        Route::patch('/offers/{myOffer}', [SellerController::class, 'updateOffer']);
        Route::post('/offers/{myOffer}/keys', [SellerController::class, 'addKeys']);
    });
});
