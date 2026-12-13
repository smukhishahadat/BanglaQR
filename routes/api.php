<?php

use App\Http\Controllers\Api\Partner;
use App\Http\Controllers\Api\PspCallbackController;
use Illuminate\Support\Facades\Route;

// POST /api/v1/psp/callback  (header X-Signature: hex HMAC-SHA256 of the raw body)
Route::prefix('v1')->group(function () {
    Route::post('psp/callback', PspCallbackController::class)
        ->middleware(['psp.signature', 'throttle:120,1'])
        ->name('api.psp.callback');
});

/*
| Third-party API: /api/partner/v1/...   Authorization: Bearer <api key>
| Auth, IP allow-list and per-client rate limiting live in the partner.auth middleware.
*/
Route::prefix('partner/v1')->middleware('partner.auth')->name('api.partner.')->group(function () {
    Route::get('merchants', [Partner\ReadController::class, 'merchants'])->middleware('partner.scope:merchants:read')->name('merchants');

    Route::post('qr', [Partner\QrCodeController::class, 'store'])->middleware('partner.scope:qr:create')->name('qr.store');
    Route::get('qr', [Partner\QrCodeController::class, 'index'])->middleware('partner.scope:qr:read')->name('qr.index');
    Route::get('qr/{id}', [Partner\QrCodeController::class, 'show'])->middleware('partner.scope:qr:read')->name('qr.show');
    Route::get('qr/{id}/image', [Partner\QrCodeController::class, 'image'])->middleware('partner.scope:qr:read')->name('qr.image');
    Route::post('qr/{id}/disable', [Partner\QrCodeController::class, 'disable'])->middleware('partner.scope:qr:disable')->name('qr.disable');

    Route::get('transactions', [Partner\ReadController::class, 'transactions'])->middleware('partner.scope:transactions:read')->name('transactions');
});
