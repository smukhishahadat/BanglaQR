<?php

use App\Http\Controllers\Api\PspCallbackController;
use Illuminate\Support\Facades\Route;

// POST /api/v1/psp/callback  (header X-Signature: hex HMAC-SHA256 of the raw body)
Route::prefix('v1')->group(function () {
    Route::post('psp/callback', PspCallbackController::class)
        ->middleware(['psp.signature', 'throttle:120,1'])
        ->name('api.psp.callback');
});
