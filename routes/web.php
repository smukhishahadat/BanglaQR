<?php

use App\Http\Controllers\Admin\ApiClientController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Backoffice\DashboardController;
use App\Http\Controllers\Backoffice\MerchantController;
use App\Http\Controllers\Accounts;
use App\Http\Controllers\Backoffice\OnboardingController;
use App\Http\Controllers\Backoffice\RefundController;
use App\Http\Controllers\Backoffice\SettlementController;
use App\Http\Controllers\Backoffice\TransactionController;
use App\Http\Controllers\Customer;
use App\Http\Controllers\Manager;
use App\Http\Controllers\Officer;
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
| Back-office routes shared by the admin, staff and officer panels
| (named admin.*, staff.*, officer.*; URLs /admin/..., /staff/..., /officer/...).
*/
$backoffice = function () {
    Route::get('merchants', [MerchantController::class, 'index'])->name('merchants.index');
    Route::get('merchants/{merchant}', [MerchantController::class, 'show'])->name('merchants.show');
    Route::post('merchants/{merchant}/review', [MerchantController::class, 'review'])->name('merchants.review');

    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('transactions/export', [TransactionController::class, 'export'])->name('transactions.export');

    Route::get('settlements', [SettlementController::class, 'index'])->name('settlements.index');
};

/* Anyone in the back office can list and raise refunds. */
$raise = function () {
    Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::get('refunds/create', [RefundController::class, 'create'])->name('refunds.create');
    Route::post('refunds', [RefundController::class, 'store'])->name('refunds.store');
};

/* Money movement: approving, holding and paying settlements; deciding and completing refunds. Admin and accounts only. */
$finance = function () {
    Route::get('settlements/export', [SettlementController::class, 'export'])->name('settlements.export');
    Route::get('settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');
    Route::post('settlements/{settlement}/approve', [SettlementController::class, 'approve'])->name('settlements.approve');
    Route::post('settlements/{settlement}/hold', [SettlementController::class, 'hold'])->name('settlements.hold');
    Route::post('settlements/{settlement}/release', [SettlementController::class, 'release'])->name('settlements.release');
    Route::post('settlements/{settlement}/pay', [SettlementController::class, 'pay'])->name('settlements.pay');

    Route::get('refunds/{refund}', [RefundController::class, 'show'])->name('refunds.show');
    Route::post('refunds/{refund}/decide', [RefundController::class, 'decide'])->name('refunds.decide');
    Route::post('refunds/{refund}/complete', [RefundController::class, 'complete'])->name('refunds.complete');
};

/*
| Maker side of merchant onboarding: admin and staff prepare and submit; the manager decides (see the manager routes).
*/
$maker = function () {
    Route::get('onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::get('onboarding/create', [OnboardingController::class, 'create'])->name('onboarding.create');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::get('onboarding/{merchant}', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::get('onboarding/{merchant}/edit', [OnboardingController::class, 'edit'])->name('onboarding.edit');
    Route::put('onboarding/{merchant}', [OnboardingController::class, 'update'])->name('onboarding.update');
    Route::post('onboarding/{merchant}/submit', [OnboardingController::class, 'submit'])->name('onboarding.submit');
    Route::delete('onboarding/{merchant}', [OnboardingController::class, 'destroy'])->name('onboarding.destroy');
};

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () use ($backoffice, $maker, $raise, $finance) {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    $backoffice();
    $maker();
    $raise();
    $finance();

    Route::patch('merchants/{merchant}/mdr', [MerchantController::class, 'updateMdr'])->name('merchants.mdr');
    Route::post('merchants/{merchant}/simulate', [MerchantController::class, 'simulate'])->name('merchants.simulate');
    Route::post('settlements/generate', [SettlementController::class, 'generate'])->name('settlements.generate');

    Route::get('api-clients', [ApiClientController::class, 'index'])->name('api-clients.index');
    Route::get('api-clients/create', [ApiClientController::class, 'create'])->name('api-clients.create');
    Route::post('api-clients', [ApiClientController::class, 'store'])->name('api-clients.store');
    Route::get('api-clients/{apiClient}', [ApiClientController::class, 'show'])->name('api-clients.show');
    Route::get('api-clients/{apiClient}/edit', [ApiClientController::class, 'edit'])->name('api-clients.edit');
    Route::put('api-clients/{apiClient}', [ApiClientController::class, 'update'])->name('api-clients.update');
    Route::post('api-clients/{apiClient}/rotate', [ApiClientController::class, 'rotate'])->name('api-clients.rotate');
    Route::patch('api-clients/{apiClient}/toggle', [ApiClientController::class, 'toggle'])->name('api-clients.toggle');
    Route::post('api-clients/{apiClient}/deliveries/{delivery}/resend', [ApiClientController::class, 'resend'])->name('api-clients.deliveries.resend');

    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::get('staff/create', [StaffController::class, 'create'])->name('staff.create');
    Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
    Route::patch('staff/{user}/toggle', [StaffController::class, 'toggle'])->name('staff.toggle');
});

Route::middleware(['auth', 'role:staff'])->prefix('staff')->name('staff.')->group(function () use ($backoffice, $maker, $raise) {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    $backoffice();
    $maker();
    $raise();
});

Route::middleware(['auth', 'role:officer'])->prefix('officer')->name('officer.')->group(function () use ($backoffice, $raise) {
    Route::get('/', [Officer\DashboardController::class, 'index'])->name('dashboard');
    Route::get('exceptions', [Officer\ExceptionController::class, 'index'])->name('exceptions.index');
    $backoffice();
    $raise();

    Route::post('settlements/generate', [SettlementController::class, 'generate'])->name('settlements.generate');
});

Route::middleware(['auth', 'role:manager'])->prefix('manager')->name('manager.')->group(function () {
    Route::get('/', [Manager\DashboardController::class, 'index'])->name('dashboard');

    Route::get('applications', [Manager\ApplicationController::class, 'index'])->name('applications.index');
    Route::post('applications/assign', [Manager\ApplicationController::class, 'assign'])->name('applications.assign');
    Route::get('applications/{merchant}', [Manager\ApplicationController::class, 'show'])->name('applications.show');
    Route::post('applications/{merchant}/assign', [Manager\ApplicationController::class, 'assignOne'])->name('applications.assign-one');
    Route::post('applications/{merchant}/kyc', [Manager\ApplicationController::class, 'kyc'])->name('applications.kyc');
    Route::post('applications/{merchant}/note', [Manager\ApplicationController::class, 'note'])->name('applications.note');
    Route::post('applications/{merchant}/decide', [Manager\ApplicationController::class, 'decide'])->name('applications.decide');
});

Route::middleware(['auth', 'role:accounts'])->prefix('accounts')->name('accounts.')->group(function () use ($backoffice, $raise, $finance) {
    Route::get('/', [Accounts\DashboardController::class, 'index'])->name('dashboard');
    $backoffice();
    $raise();
    $finance();
});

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

    Route::get('refunds', [Customer\RefundController::class, 'index'])->name('refunds.index');
    Route::get('refunds/create', [Customer\RefundController::class, 'create'])->name('refunds.create');
    Route::post('refunds', [Customer\RefundController::class, 'store'])->name('refunds.store');
});
