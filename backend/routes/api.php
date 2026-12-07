<?php

use App\Http\Controllers\Api\Buyer;
use App\Http\Controllers\Api\Public;
use App\Http\Controllers\Api\Staff;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => ['status' => 'ok', 'time' => now()->toIso8601String()]);

    // ---------------------------------------------------------------- Public
    Route::prefix('public')->middleware('throttle:public')->group(function () {
        Route::get('brands/{slug}', [Public\BrandController::class, 'show']);
        Route::get('brands/{slug}/models', [Public\BrandController::class, 'models']);
        Route::get('qr/model/{token}', [Public\BrandController::class, 'modelByToken']);
        Route::get('qr/unit/{token}', [Public\BrandController::class, 'unitByToken']);
    });

    // ----------------------------------------------------------------- Buyer
    Route::prefix('buyer')->group(function () {
        Route::middleware('throttle:buyer-auth')->group(function () {
            Route::post('auth/request-code', [Buyer\AuthController::class, 'requestCode']);
            Route::post('auth/verify', [Buyer\AuthController::class, 'verify']);
        });

        Route::middleware('buyer')->group(function () {
            Route::post('auth/logout', [Buyer\AuthController::class, 'logout']);
            Route::get('me', [Buyer\ProfileController::class, 'show']);
            Route::put('me', [Buyer\ProfileController::class, 'update']);
        });
    });

    // ----------------------------------------------------------------- Staff
    Route::middleware('throttle:staff-login')->group(function () {
        Route::post('auth/register', [Staff\AuthController::class, 'register']);
        Route::post('auth/login', [Staff\AuthController::class, 'login']);
    });

    Route::middleware('staff')->group(function () {
        Route::post('auth/logout', [Staff\AuthController::class, 'logout']);
        Route::get('auth/me', [Staff\AuthController::class, 'me']);
    });

    Route::middleware('staff:owner')->group(function () {
        Route::get('brand', [Staff\BrandSettingsController::class, 'show']);
        Route::match(['put', 'post'], 'brand', [Staff\BrandSettingsController::class, 'update']);
        Route::apiResource('staff-users', Staff\StaffUserController::class)->parameters(['staff-users' => 'staffUser']);
        Route::apiResource('service-centers', Staff\ServiceCenterController::class)->except('index')->parameters(['service-centers' => 'serviceCenter']);
        Route::apiResource('problem-categories', Staff\ProblemCategoryController::class)->except('index')->parameters(['problem-categories' => 'problemCategory']);
    });

    // Lists that support and technicians also need (read-only).
    Route::middleware('staff')->group(function () {
        Route::get('service-centers', [Staff\ServiceCenterController::class, 'index']);
        Route::get('problem-categories', [Staff\ProblemCategoryController::class, 'index']);
    });
});
