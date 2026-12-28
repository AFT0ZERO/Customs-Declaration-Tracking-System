<?php

use App\Http\Controllers\CustomDeclarationController;
use App\Http\Controllers\InvoiceStamperController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;




Route::get('/', function () {
    return view('login');
});

Route::get('/dashboard', [CustomDeclarationController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

Route::post('/declaration/store', [CustomDeclarationController::class, 'store'])->name('declaration.store');
Route::post('/declaration/store-bulk', [CustomDeclarationController::class, 'storeBulk'])
    ->middleware(['auth', 'verified'])
    ->name('declaration.storeBulk');
Route::put('/declaration/update/{id}', [CustomDeclarationController::class, 'updateStatus'])->name('declaration.updateStatus');
Route::get('/declaration/history/{id}', [CustomDeclarationController::class, 'showHistory'])->name('declaration.showHistory');
Route::get('declaration/restore', [CustomDeclarationController::class, "showRestore"])->name("declaration.showRestore");
Route::get('dashboard/restore/{id}', [CustomDeclarationController::class, "restore"])->name("declaration.restore");

Route::post('/declaration/mass-update', [CustomDeclarationController::class, 'massUpdateStatus'])->name('declaration.massUpdateStatus');
Route::post('/declaration/mass-restore', [CustomDeclarationController::class, 'massRestore'])->name('declaration.massRestore');


// any logged-in user
Route::get('/analytics', [CustomDeclarationController::class, 'showAnalytics'])
    ->middleware(['auth', 'verified'])
    ->name('analytics');

// invoice stamper: any logged-in user
Route::middleware(['auth', 'verified'])->prefix('stamper')->name('stamper.')->group(function () {
    Route::get('/', [InvoiceStamperController::class, 'index'])->name('index');
    Route::post('/', [InvoiceStamperController::class, 'store'])->name('store');
    Route::get('/{job}', [InvoiceStamperController::class, 'review'])->name('review');
    Route::post('/{job}/invoices', [InvoiceStamperController::class, 'upload'])->name('upload');
    Route::post('/{job}/download', [InvoiceStamperController::class, 'download'])->name('download');
});

// admin only
Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::resource('users', UserController::class)->except(['show']);
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::delete('/declaration/force-delete/{id}', [CustomDeclarationController::class, 'forceDelete'])
    ->name('declaration.forceDelete');
    Route::post('/declaration/mass-force-delete', [CustomDeclarationController::class, 'massForceDelete'])
    ->name('declaration.massForceDelete');
});

require __DIR__ . '/auth.php';
