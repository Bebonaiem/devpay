<?php

use App\Http\Controllers\Api\V1\InvoiceController as V1InvoiceController;
use App\Http\Controllers\Api\V1\ServiceController as V1ServiceController;
use App\Models\OAuthClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    $actor = $request->user();
    $user = $actor instanceof OAuthClient ? $actor->user : $actor;

    $payload = [
        'id' => $user->id,
        'name' => $user->name,
        'first_name' => $user->first_name,
        'last_name' => $user->last_name,
        'email' => $user->email,
        'email_verified_at' => $user->email_verified_at,
        'locale' => $user->locale,
    ];

    if ($actor instanceof OAuthClient) {
        $payload['oauth_client_id'] = $actor->client_id;
        $payload['oauth_client_name'] = $actor->name;
    }

    return $payload;
})->middleware(['auth:sanctum', 'throttle:api']);

Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('services', [V1ServiceController::class, 'index']);
    Route::get('services/{service}', [V1ServiceController::class, 'show']);
    Route::post('services/{service}/reinstall', [V1ServiceController::class, 'reinstall']);
    Route::get('invoices', [V1InvoiceController::class, 'index']);
    Route::get('invoices/{invoice}', [V1InvoiceController::class, 'show']);
});
