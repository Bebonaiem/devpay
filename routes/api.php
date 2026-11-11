<?php

use App\Http\Controllers\Api\V1\InvoiceController as V1InvoiceController;
use App\Http\Controllers\Api\V1\ServiceController as V1ServiceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware(['auth:sanctum', 'throttle:api']);

Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('services', [V1ServiceController::class, 'index']);
    Route::get('services/{service}', [V1ServiceController::class, 'show']);
    Route::post('services/{service}/reinstall', [V1ServiceController::class, 'reinstall']);
    Route::get('invoices', [V1InvoiceController::class, 'index']);
    Route::get('invoices/{invoice}', [V1InvoiceController::class, 'show']);
});
