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
            Route::post('me/export', [Buyer\ProfileController::class, 'export']);
            Route::delete('me', [Buyer\ProfileController::class, 'destroy']);
            Route::get('warranties', [Buyer\WarrantyController::class, 'index']);
            Route::post('warranties', [Buyer\WarrantyController::class, 'store']);
            Route::get('warranties/{id}', [Buyer\WarrantyController::class, 'show'])->whereNumber('id');
            Route::get('warranties/{id}/receipt', [Buyer\WarrantyController::class, 'receipt'])->whereNumber('id');
            Route::get('problem-categories', [Buyer\ClaimController::class, 'categories']);
            Route::get('claims', [Buyer\ClaimController::class, 'index']);
            Route::post('claims', [Buyer\ClaimController::class, 'store']);
            Route::get('claims/{id}', [Buyer\ClaimController::class, 'show'])->whereNumber('id');
            Route::post('claims/{id}/messages', [Buyer\ClaimController::class, 'message'])->whereNumber('id');
            Route::get('claims/{id}/attachments/{attachmentId}', [Buyer\ClaimController::class, 'attachment'])->whereNumber(['id', 'attachmentId']);
            Route::get('inbox', [Buyer\InboxController::class, 'index']);
            Route::get('points', [Buyer\PointsController::class, 'points']);
            Route::get('rewards', [Buyer\PointsController::class, 'rewards']);
            Route::post('redemptions', [Buyer\PointsController::class, 'redeem']);
            Route::post('inbox/read-all', [Buyer\InboxController::class, 'readAll']);
            Route::post('inbox/{id}/read', [Buyer\InboxController::class, 'read'])->whereNumber('id');
            Route::get('recall-notices/pending-safety', [Buyer\InboxController::class, 'pendingSafety']);
            Route::post('recall-notices/{id}/acknowledge', [Buyer\InboxController::class, 'acknowledge'])->whereNumber('id');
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
        // Catalog
        Route::get('models/{model}/qr', [Staff\ProductModelController::class, 'qr']);
        Route::post('models/{model}/regenerate-token', [Staff\ProductModelController::class, 'regenerateToken']);
        Route::get('models/{model}/serials', [Staff\ProductModelController::class, 'serials']);
        Route::post('models/{model}/unit-qr-export', [Staff\ProductModelController::class, 'unitQrExport']);
        Route::post('models/{model}', [Staff\ProductModelController::class, 'update']); // multipart update
        Route::apiResource('models', Staff\ProductModelController::class)->except('index');
        Route::get('serial-imports/template', [Staff\SerialImportController::class, 'template']);
        Route::get('serial-imports', [Staff\SerialImportController::class, 'index']);
        Route::post('serial-imports', [Staff\SerialImportController::class, 'store']);
        Route::post('serial-imports/{serialImport}/apply', [Staff\SerialImportController::class, 'apply']);
        Route::post('serial-imports/{serialImport}/rollback', [Staff\SerialImportController::class, 'rollback']);
        Route::patch('serials/{serial}', [Staff\SerialController::class, 'update']);

        Route::apiResource('problem-categories', Staff\ProblemCategoryController::class)->except('index')->parameters(['problem-categories' => 'problemCategory']);
    });

    // Owner + support
    Route::middleware('staff:owner,support')->group(function () {
        Route::get('warranties', [Staff\WarrantyController::class, 'index']);
        Route::get('warranties/{warranty}', [Staff\WarrantyController::class, 'show']);
        Route::get('warranties/{warranty}/receipt', [Staff\WarrantyController::class, 'receipt']);
        Route::post('warranties/{warranty}/approve', [Staff\WarrantyController::class, 'approve']);
        Route::post('warranties/{warranty}/reject', [Staff\WarrantyController::class, 'reject']);
        Route::post('warranties/{warranty}/void', [Staff\WarrantyController::class, 'void']);
        Route::post('warranties/{warranty}/extensions', [Staff\WarrantyController::class, 'addExtension']);
        Route::get('recalls', [Staff\RecallController::class, 'index']);
        Route::get('dashboard', Staff\DashboardController::class);
        Route::get('buyers', [Staff\BuyerController::class, 'index']);
        Route::get('buyers/{buyer}', [Staff\BuyerController::class, 'show'])->whereNumber('buyer');
        Route::get('recalls/{recall}', [Staff\RecallController::class, 'show']);
        Route::get('recalls/{recall}/preview', [Staff\RecallController::class, 'preview']);
        Route::get('recalls/{recall}/notices', [Staff\RecallController::class, 'notices']);
    });

    // Recalls: only the owner creates, publishes, closes and marks notices resolved.
    Route::middleware('staff:owner')->group(function () {
        Route::get('buyers/export', [Staff\BuyerController::class, 'export']);
        Route::get('rewards', [Staff\RewardController::class, 'index']);
        Route::post('rewards', [Staff\RewardController::class, 'store']);
        Route::put('rewards/{reward}', [Staff\RewardController::class, 'update']);
        Route::delete('rewards/{reward}', [Staff\RewardController::class, 'destroy']);
        Route::post('recalls', [Staff\RecallController::class, 'store']);
        Route::put('recalls/{recall}', [Staff\RecallController::class, 'update']);
        Route::delete('recalls/{recall}', [Staff\RecallController::class, 'destroy']);
        Route::post('recalls/{recall}/publish', [Staff\RecallController::class, 'publish']);
        Route::post('recalls/{recall}/close', [Staff\RecallController::class, 'close']);
        Route::patch('recall-notices/{id}', [Staff\RecallController::class, 'updateNotice'])->whereNumber('id');
    });

    // Lists that support and technicians also need (read-only).
    Route::middleware('staff')->group(function () {
        // Claims: every role, technicians restricted by ClaimPolicy and query scope.
        Route::get('claims', [Staff\ClaimController::class, 'index']);
        Route::get('claims/{claim}', [Staff\ClaimController::class, 'show']);
        Route::patch('claims/{claim}/status', [Staff\ClaimController::class, 'status']);
        Route::patch('claims/{claim}/assign', [Staff\ClaimController::class, 'assign']);
        Route::post('claims/{claim}/messages', [Staff\ClaimController::class, 'message']);
        Route::post('claims/{claim}/attachments', [Staff\ClaimController::class, 'attachment']);
        Route::get('claims/{claim}/attachments/{attachmentId}', [Staff\ClaimController::class, 'file'])->whereNumber('attachmentId');
        Route::get('claims/{claim}/receipt', [Staff\ClaimController::class, 'receipt']);
        Route::get('technicians', fn () => \App\Models\StaffUser::where('role', 'technician')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_center_id']));
        Route::get('service-centers', [Staff\ServiceCenterController::class, 'index']);
        Route::get('problem-categories', [Staff\ProblemCategoryController::class, 'index']);
        Route::get('models', [Staff\ProductModelController::class, 'index']);
    });
});
