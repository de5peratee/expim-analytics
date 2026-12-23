<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'overview'])->name('overview');
Route::get('/operations', [DashboardController::class, 'operations'])->name('operations');
Route::get('/stock', [DashboardController::class, 'stock'])->name('stock');
Route::get('/system', [DashboardController::class, 'system'])->name('system');
Route::get('/system/docx', [DashboardController::class, 'systemDocx'])->name('system.docx');

Route::post('/operations/receipts', [DashboardController::class, 'storeReceipt'])->name('receipts.store');
Route::post('/operations/sales', [DashboardController::class, 'storeSale'])->name('sales.store');
