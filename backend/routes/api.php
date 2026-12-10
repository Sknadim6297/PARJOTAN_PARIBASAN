<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\MasterFranchiseController;
use App\Http\Controllers\FranchiseController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\TourPackageController;
use Illuminate\Support\Facades\Route;

Route::middleware('cache.headers:no_store')->group(function (): void {
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:admin-login');
    Route::middleware(['auth:sanctum', 'admin'])->group(function (): void {
        Route::get('/user', [SessionController::class, 'show']);
        Route::post('/logout', [SessionController::class, 'destroy']);
        Route::get('/admin/dashboard', AdminDashboardController::class);
        Route::prefix('/admin/master-franchises')->controller(MasterFranchiseController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::get('/options', 'options');
            Route::post('/', 'store');
            Route::get('/{id}', 'show')->where('id', 'PPMF[0-9]{6}');
            Route::put('/{id}', 'update')->where('id', 'PPMF[0-9]{6}');
        });
        Route::prefix('/admin/franchises')->controller(FranchiseController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('/{id}', 'show')->where('id', 'PPFR[0-9]{6}');
            Route::put('/{id}', 'update')->where('id', 'PPFR[0-9]{6}');
            Route::get('/{id}/financial-summary', [PaymentController::class, 'summary'])->where('id', 'PPFR[0-9]{6}');
            Route::get('/{id}/payments', [PaymentController::class, 'index'])->where('id', 'PPFR[0-9]{6}');
            Route::post('/{id}/payments', [PaymentController::class, 'store'])->where('id', 'PPFR[0-9]{6}');
        });
        Route::prefix('/admin/payments')->controller(PaymentController::class)->group(function (): void {
            Route::get('/', 'all');
            Route::get('/{paymentId}', 'show');
            Route::post('/{paymentId}/approve', 'approve');
            Route::post('/{paymentId}/reject', 'reject');
            Route::get('/{paymentId}/receipt', 'receipt');
            Route::get('/{paymentId}/proof', 'proof');
        });
        Route::prefix('/admin/tour-packages')->controller(TourPackageController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('/{id}', 'show')->where('id', 'PPTR[0-9]{6}');
            Route::post('/{id}', 'update')->where('id', 'PPTR[0-9]{6}');
            Route::put('/{id}', 'update')->where('id', 'PPTR[0-9]{6}');
            Route::patch('/{id}/status', 'status')->where('id', 'PPTR[0-9]{6}');
            Route::get('/{packageId}/images/{imageId}', 'image')->where(['packageId' => 'PPTR[0-9]{6}', 'imageId' => '[0-9]+'])->name('admin-tour-package-image');
        });
    });
    Route::middleware(['auth:sanctum', 'role:master_franchise'])->prefix('/master/franchises')->controller(FranchiseController::class)->group(function (): void {
        Route::get('/sponsor', 'sponsorLookup');
        Route::post('/', 'storeForSponsor');
    });
    Route::middleware(['auth:sanctum', 'role:master_franchise'])->prefix('/master/franchises')->controller(PaymentController::class)->group(function (): void {
        Route::get('/{id}/financial-summary', 'summary')->where('id', 'PPFR[0-9]{6}');
        Route::get('/{id}/payments', 'index')->where('id', 'PPFR[0-9]{6}');
        Route::post('/{id}/payments', 'store')->where('id', 'PPFR[0-9]{6}');
    });
    Route::middleware(['auth:sanctum', 'role:master_franchise,franchise'])->prefix('/tour-packages')->controller(TourPackageController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{id}', 'show')->where('id', 'PPTR[0-9]{6}');
        Route::get('/{packageId}/images/{imageId}', 'image')->where(['packageId' => 'PPTR[0-9]{6}', 'imageId' => '[0-9]+'])->name('tour-package-image');
    });
});
