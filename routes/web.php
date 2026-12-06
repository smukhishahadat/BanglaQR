<?php

use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Backoffice\DashboardController;
use App\Http\Controllers\Backoffice\MerchantController;
use App\Http\Controllers\Backoffice\SettlementController;
use App\Http\Controllers\Backoffice\TransactionController;
use App\Http\Controllers\Customer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? Auth::user()->homeRoute() : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login']);
    Route::get('register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register']);
});
Route::post('logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
| Back-office routes shared by the admin and staff panels
| (named admin.* and staff.*, URLs /admin/... and /staff/...).
*/
$backoffice = function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('merchants', [MerchantController::class, 'index'])->name('merchants.index');
    Route::get('merchants/{merchant}', [MerchantController::class, 'show'])->name('merchants.show');
    Route::post('merchants/{merchant}/review', [MerchantController::class, 'review'])->name('merchants.review');

    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('transactions/export', [TransactionController::class, 'export'])->name('transactions.export');

    Route::get('settlements', [SettlementController::class, 'index'])->name('settlements.index');
    Route::post('settlements/{settlement}/pay', [SettlementController::class, 'pay'])->name('settlements.pay');
};

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () use ($backoffice) {
    $backoffice();

    Route::patch('merchants/{merchant}/mdr', [MerchantController::class, 'updateMdr'])->name('merchants.mdr');
    Route::post('merchants/{merchant}/simulate', [MerchantController::class, 'simulate'])->name('merchants.simulate');
    Route::post('settlements/generate', [SettlementController::class, 'generate'])->name('settlements.generate');

    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::get('staff/create', [StaffController::class, 'create'])->name('staff.create');
    Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
    Route::patch('staff/{user}/toggle', [StaffController::class, 'toggle'])->name('staff.toggle');
});

Route::middleware(['auth', 'role:staff'])->prefix('staff')->name('staff.')->group($backoffice);

Route::middleware(['auth', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/', [Customer\DashboardController::class, 'index'])->name('dashboard');

    Route::get('profile', [Customer\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [Customer\ProfileController::class, 'update'])->name('profile.update');

    Route::get('qr', [Customer\QrCodeController::class, 'index'])->name('qr.index');
    Route::get('qr/create', [Customer\QrCodeController::class, 'create'])->name('qr.create');
    Route::post('qr', [Customer\QrCodeController::class, 'store'])->name('qr.store');
    Route::get('qr/{qrCode}', [Customer\QrCodeController::class, 'show'])->name('qr.show');
    Route::get('qr/{qrCode}/download', [Customer\QrCodeController::class, 'download'])->name('qr.download');
    Route::patch('qr/{qrCode}/disable', [Customer\QrCodeController::class, 'disable'])->name('qr.disable');

    Route::get('transactions', [Customer\TransactionController::class, 'index'])->name('transactions.index');
    Route::get('settlements', [Customer\SettlementController::class, 'index'])->name('settlements.index');
});
