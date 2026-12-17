<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\SocialAuthController;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Mail;
use App\Http\Controllers\Api\SpinController;




// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

Route::post('/register', [ AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [ AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/auth/apple', [SocialAuthController::class, 'appleLogin']);
Route::post('/track-order', [ OrderController::class, 'track']);


// Mobile password recovery
Route::post('/mobile-forgot-password', [AuthController::class, 'MobileForgotPassword'])->middleware('throttle:5,1');
Route::post('/mobile_verify-reset-otp', [AuthController::class, 'MobileVerifyResetOtp'])->middleware('throttle:10,1');
Route::post('/mobile_reset-password', [AuthController::class, 'MobileResetPassword'])->middleware('throttle:10,1');
Route::post('/mobile_resend-reset-otp', [AuthController::class, 'MobileResendResetOtp'])->middleware('throttle:5,1');


Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:5,1');

Route::get('/products', [ProductController::class, 'index']);
Route::get('/images', [ImageController::class, 'index']);
Route::get('/app-version', function () {
    return response()->json([
        'status' => 'success',
        'data' => [
            'android' => [
                'version_name' => env('ANDROID_LATEST_VERSION', '1.0.2'),
                'version_code' => (int) env('ANDROID_LATEST_VERSION_CODE', 50),
                'store_url' => env('ANDROID_STORE_URL', 'https://play.google.com/store/apps/details?id=com.codewithsas.solarvast'),
                'force_update' => filter_var(env('ANDROID_FORCE_UPDATE', false), FILTER_VALIDATE_BOOLEAN),
            ],
            'ios' => [
                'version_name' => env('IOS_LATEST_VERSION', '1.0.2'),
                'version_code' => (int) env('IOS_LATEST_BUILD_NUMBER', 50),
                'store_url' => env('IOS_STORE_URL', 'https://apps.apple.com/search?term=SolarVast'),
                'force_update' => filter_var(env('IOS_FORCE_UPDATE', false), FILTER_VALIDATE_BOOLEAN),
            ],
        ],
    ]);
});
Route::get('/product/{id}', [ProductController::class, 'show']);
Route::post('/order', [OrderController::class, 'store'])->middleware('throttle:10,1');
Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/chat/token', [ChatController::class, 'generateToken']);
    Route::post('/chat/channel', [ChatController::class, 'createChannel']);

    Route::post('/user/update', [AuthController::class, 'update']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::delete('/user/delete-account', [AuthController::class, 'delete']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('admin')->group(function () {
        Route::get('/users', [ AuthController::class, 'AllUsers']);
        Route::post('/accounts', [AccountController::class, 'store']);
        Route::get('/accounts', [AccountController::class, 'index']);
        Route::get('/accounts/{id}', [AccountController::class, 'show']);
        Route::put('/accounts/{id}', [AccountController::class, 'update']);
        Route::delete('/accounts/{id}', [AccountController::class, 'destroy']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::post('/product/{id}', [ProductController::class, 'update']);
        Route::delete('/product/{id}', [ProductController::class, 'destroy']);
        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/order/{id}', [OrderController::class, 'updateStatus']);
        Route::post('/images/upload', [ImageController::class, 'upload']);
        Route::put('/images/{id}', [ImageController::class, 'update']);
        Route::delete('/images/{id}', [ImageController::class, 'destroy']);
    });

    Route::get('/cart', [CartController::class, 'index']);
    Route::post('/cart/add', [CartController::class, 'addToCart']);
    Route::put('/cart/{cartItemId}', [CartController::class, 'updateQuantity']);
    Route::delete('/cart/{cartItemId}', [CartController::class, 'removeFromCart']);
    Route::delete('/cart', [CartController::class, 'clearCart']);
    Route::get('/cart/summary', [CartController::class, 'getCartSummary']);
});
