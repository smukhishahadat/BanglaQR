<?php

use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\ApiClientController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Backoffice\DashboardController;
use App\Http\Controllers\Backoffice\DisputeController;
use App\Http\Controllers\Backoffice\MerchantController;
use App\Http\Controllers\Customer;
use App\Http\Controllers\Accounts;
use App\Http\Controllers\Backoffice\OnboardingController;
use App\Http\Controllers\Backoffice\QrCodeController;
use App\Http\Controllers\Backoffice\RefundController;
use App\Http\Controllers\Backoffice\SearchController;
use App\Http\Controllers\Backoffice\TerminalRequestController;
use App\Http\Controllers\Backoffice\SettlementController;
use App\Http\Controllers\Backoffice\TransactionController;
use App\Http\Controllers\MerchantPortal;
use App\Http\Controllers\Manager;
use App\Http\Controllers\Officer;
use App\Http\Controllers\Risk;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? Auth::user()->homeRoute() : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login']);
    Route::get('register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register']);
    Route::get('register/customer', [AuthController::class, 'showRegisterCustomer'])->name('register.customer');
    Route::post('register/customer', [AuthController::class, 'registerCustomer']);
});
Route::post('logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
| Back-office routes shared by the admin, staff, risk and accounts panels
| (named admin.*, staff.*, risk.*; URLs /admin/..., /staff/..., /risk/...).
*/
$backoffice = function () {
    Route::get('search', SearchController::class)->name('search');

    Route::get('qr', [QrCodeController::class, 'index'])->name('qr.index');
    Route::get('qr/{qrCode}', [QrCodeController::class, 'show'])->whereNumber('qrCode')->name('qr.show');
    Route::get('qr/{qrCode}/download', [QrCodeController::class, 'download'])->whereNumber('qrCode')->name('qr.download');
    Route::patch('qr/{qrCode}/disable', [QrCodeController::class, 'disable'])->whereNumber('qrCode')->name('qr.disable');

    Route::get('merchants', [MerchantController::class, 'index'])->name('merchants.index');
    Route::get('merchants/{merchant}', [MerchantController::class, 'show'])->name('merchants.show');
    Route::post('merchants/{merchant}/review', [MerchantController::class, 'review'])->name('merchants.review');

    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('transactions/export', [TransactionController::class, 'export'])->name('transactions.export');

    Route::get('settlements', [SettlementController::class, 'index'])->name('settlements.index');
};

/* Customer disputes: worked by admin, staff, risk and accounts. */
$disputes = function () {
    Route::get('disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::get('disputes/{dispute}', [DisputeController::class, 'show'])->whereNumber('dispute')->name('disputes.show');
    Route::post('disputes/{dispute}/review', [DisputeController::class, 'review'])->name('disputes.review');
    Route::post('disputes/{dispute}/refund', [DisputeController::class, 'refund'])->name('disputes.refund');
    Route::post('disputes/{dispute}/resolve', [DisputeController::class, 'resolve'])->name('disputes.resolve');
    Route::post('disputes/{dispute}/reject', [DisputeController::class, 'reject'])->name('disputes.reject');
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
    Route::get('qr/create', [QrCodeController::class, 'create'])->name('qr.create');
    Route::post('qr', [QrCodeController::class, 'store'])->name('qr.store');

    Route::get('terminals', [TerminalRequestController::class, 'index'])->name('terminals.index');
    Route::post('terminals/{terminalRequest}', [TerminalRequestController::class, 'update'])->name('terminals.update');

    Route::get('onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::get('onboarding/create', [OnboardingController::class, 'create'])->name('onboarding.create');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::get('onboarding/{merchant}', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::get('onboarding/{merchant}/edit', [OnboardingController::class, 'edit'])->name('onboarding.edit');
    Route::put('onboarding/{merchant}', [OnboardingController::class, 'update'])->name('onboarding.update');
    Route::post('onboarding/{merchant}/submit', [OnboardingController::class, 'submit'])->name('onboarding.submit');
    Route::delete('onboarding/{merchant}', [OnboardingController::class, 'destroy'])->name('onboarding.destroy');
};

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () use ($backoffice, $maker, $raise, $finance, $disputes) {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    $backoffice();
    $maker();
    $raise();
    $finance();
    $disputes();

    Route::patch('merchants/{merchant}/mdr', [MerchantController::class, 'updateMdr'])->name('merchants.mdr');
    Route::post('merchants/{merchant}/simulate', [MerchantController::class, 'simulate'])->name('merchants.simulate');
    Route::post('settlements/generate', [SettlementController::class, 'generate'])->name('settlements.generate');

    Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit.index');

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
    Route::put('staff/{user}/officer', [StaffController::class, 'officerProfile'])->name('staff.officer');
});

Route::middleware(['auth', 'role:staff'])->prefix('staff')->name('staff.')->group(function () use ($backoffice, $maker, $raise, $disputes) {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    $backoffice();
    $maker();
    $raise();
    $disputes();
});

Route::middleware(['auth', 'role:risk'])->prefix('risk')->name('risk.')->group(function () use ($backoffice, $raise, $disputes) {
    Route::get('/', [Risk\DashboardController::class, 'index'])->name('dashboard');
    Route::get('exceptions', [Risk\ExceptionController::class, 'index'])->name('exceptions.index');
    $backoffice();
    $raise();
    $disputes();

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

Route::middleware(['auth', 'role:accounts'])->prefix('accounts')->name('accounts.')->group(function () use ($backoffice, $raise, $finance, $disputes) {
    Route::get('/', [Accounts\DashboardController::class, 'index'])->name('dashboard');
    $backoffice();
    $raise();
    $finance();
    $disputes();
});

Route::middleware(['auth', 'role:merchant'])->prefix('merchant')->name('merchant.')->group(function () {
    Route::get('/', [MerchantPortal\DashboardController::class, 'index'])->name('dashboard');

    Route::get('profile', [MerchantPortal\ProfileController::class, 'edit'])->name('profile.edit');

    Route::get('outlets', [MerchantPortal\OutletController::class, 'index'])->name('outlets.index');
    Route::post('outlets', [MerchantPortal\OutletController::class, 'store'])->name('outlets.store');
    Route::post('outlets/switch', [MerchantPortal\OutletController::class, 'switch'])->name('outlets.switch');
    Route::put('outlets/{outlet}', [MerchantPortal\OutletController::class, 'update'])->name('outlets.update');
    Route::patch('outlets/{outlet}/toggle', [MerchantPortal\OutletController::class, 'toggle'])->name('outlets.toggle');
    Route::post('cashiers', [MerchantPortal\OutletController::class, 'storeCashier'])->name('cashiers.store');
    Route::patch('cashiers/{cashier}/toggle', [MerchantPortal\OutletController::class, 'toggleCashier'])->name('cashiers.toggle');
    Route::delete('cashiers/{cashier}', [MerchantPortal\OutletController::class, 'destroyCashier'])->name('cashiers.destroy');

    Route::get('reports', [MerchantPortal\ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [MerchantPortal\ReportController::class, 'export'])->name('reports.export');

    Route::get('support', [MerchantPortal\SupportController::class, 'index'])->name('support.index');
    Route::put('profile', [MerchantPortal\ProfileController::class, 'update'])->name('profile.update');

    Route::get('qr', [MerchantPortal\QrCodeController::class, 'index'])->name('qr.index');
    Route::get('qr/create', [MerchantPortal\QrCodeController::class, 'create'])->name('qr.create');
    Route::post('qr', [MerchantPortal\QrCodeController::class, 'store'])->name('qr.store');
    Route::get('qr/{qrCode}', [MerchantPortal\QrCodeController::class, 'show'])->name('qr.show');
    Route::get('qr/{qrCode}/download', [MerchantPortal\QrCodeController::class, 'download'])->name('qr.download');
    Route::patch('qr/{qrCode}/disable', [MerchantPortal\QrCodeController::class, 'disable'])->name('qr.disable');

    Route::get('transactions', [MerchantPortal\TransactionController::class, 'index'])->name('transactions.index');
    Route::get('settlements', [MerchantPortal\SettlementController::class, 'index'])->name('settlements.index');

    Route::get('refunds', [MerchantPortal\RefundController::class, 'index'])->name('refunds.index');
    Route::get('refunds/create', [MerchantPortal\RefundController::class, 'create'])->name('refunds.create');
    Route::post('refunds', [MerchantPortal\RefundController::class, 'store'])->name('refunds.store');
});

/* The customer portal: people who pay merchants. */
Route::middleware(['auth', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/', [Customer\DashboardController::class, 'index'])->name('dashboard');
    Route::get('search', Customer\SearchController::class)->name('search');

    Route::get('pay', [Customer\PayController::class, 'index'])->name('pay.index');
    Route::post('pay/resolve', [Customer\PayController::class, 'resolve'])->name('pay.resolve');
    Route::get('pay/merchant/{merchant}', [Customer\PayController::class, 'merchant'])->name('pay.merchant');
    Route::get('pay/confirm', [Customer\PayController::class, 'confirm'])->name('pay.confirm');
    Route::post('pay', [Customer\PayController::class, 'store'])->middleware('throttle:20,1')->name('pay.store');

    Route::get('payments', [Customer\PaymentController::class, 'index'])->name('payments.index');
    Route::get('payments/statement', [Customer\PaymentController::class, 'statement'])->name('payments.statement');
    Route::get('payments/statement.csv', [Customer\PaymentController::class, 'csv'])->name('payments.statement.csv');
    Route::get('payments/{transaction}', [Customer\PaymentController::class, 'show'])->whereNumber('transaction')->name('payments.show');

    Route::get('merchants', [Customer\SavedMerchantController::class, 'index'])->name('merchants.index');
    Route::post('merchants', [Customer\SavedMerchantController::class, 'store'])->name('merchants.store');
    Route::delete('merchants/{merchant}', [Customer\SavedMerchantController::class, 'destroy'])->name('merchants.destroy');

    Route::get('accounts', [Customer\AccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [Customer\AccountController::class, 'store'])->name('accounts.store');
    Route::post('accounts/{account}/verify', [Customer\AccountController::class, 'verify'])->middleware('throttle:10,1')->name('accounts.verify');
    Route::post('accounts/{account}/resend', [Customer\AccountController::class, 'resend'])->middleware('throttle:5,1')->name('accounts.resend');
    Route::patch('accounts/{account}/default', [Customer\AccountController::class, 'makeDefault'])->name('accounts.default');
    Route::delete('accounts/{account}', [Customer\AccountController::class, 'destroy'])->name('accounts.destroy');

    Route::get('security', [Customer\SecurityController::class, 'index'])->name('security.index');
    Route::put('security/limits', [Customer\SecurityController::class, 'limits'])->name('security.limits');
    Route::put('security/pin', [Customer\SecurityController::class, 'pin'])->name('security.pin');
    Route::post('security/pause', [Customer\SecurityController::class, 'pause'])->name('security.pause');
    Route::put('security/password', [Customer\SecurityController::class, 'password'])->name('security.password');

    Route::get('disputes', [Customer\DisputeController::class, 'index'])->name('disputes.index');
    Route::get('disputes/create', [Customer\DisputeController::class, 'create'])->name('disputes.create');
    Route::post('disputes', [Customer\DisputeController::class, 'store'])->name('disputes.store');
    Route::get('disputes/{dispute}', [Customer\DisputeController::class, 'show'])->whereNumber('dispute')->name('disputes.show');

    Route::get('support', [Customer\SupportController::class, 'index'])->name('support.index');
});

/* The Acquiring Officer: field onboarding of merchants, KYC, QR issuance, visits, terminals, targets. */
Route::middleware(['auth', 'role:officer'])->prefix('officer')->name('officer.')->group(function () {
    Route::get('/', [Officer\DashboardController::class, 'index'])->name('dashboard');
    Route::get('search', Officer\SearchController::class)->name('search');

    // My merchants and their applications. Names match the shared maker controller, which redirects to them.
    Route::get('merchants', [Officer\ApplicationController::class, 'index'])->name('onboarding.index');
    Route::get('merchants/{merchant}', [Officer\ApplicationController::class, 'show'])->whereNumber('merchant')->name('onboarding.show');
    Route::post('merchants/{merchant}/documents', [Officer\ApplicationController::class, 'documents'])->name('applications.documents');
    Route::post('merchants/{merchant}/field', [Officer\ApplicationController::class, 'field'])->name('applications.field');
    Route::post('merchants/{merchant}/reopen', [Officer\ApplicationController::class, 'reopen'])->name('applications.reopen');
    Route::get('kyc', [Officer\ApplicationController::class, 'kyc'])->name('kyc.index');

    Route::post('applications/quick', [Officer\ApplicationController::class, 'quick'])->name('applications.quick');
    Route::get('applications/bulk', [Officer\BulkUploadController::class, 'create'])->name('applications.bulk');
    Route::get('applications/bulk/template', [Officer\BulkUploadController::class, 'template'])->name('applications.bulk.template');
    Route::post('applications/bulk', [Officer\BulkUploadController::class, 'store'])->name('applications.bulk.store');

    // The full application form, shared with admin and staff.
    Route::get('onboarding/create', [OnboardingController::class, 'create'])->name('onboarding.create');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::get('onboarding/{merchant}/edit', [OnboardingController::class, 'edit'])->name('onboarding.edit');
    Route::put('onboarding/{merchant}', [OnboardingController::class, 'update'])->name('onboarding.update');
    Route::post('onboarding/{merchant}/submit', [OnboardingController::class, 'submit'])->name('onboarding.submit');
    Route::delete('onboarding/{merchant}', [OnboardingController::class, 'destroy'])->name('onboarding.destroy');

    Route::get('qr', [Officer\QrIssuanceController::class, 'index'])->name('qr.index');
    Route::post('qr/issue/{merchant}', [Officer\QrIssuanceController::class, 'issue'])->name('qr.issue');
    Route::get('qr/{qrCode}', [Officer\QrIssuanceController::class, 'show'])->whereNumber('qrCode')->name('qr.show');
    Route::get('qr/{qrCode}/download', [Officer\QrIssuanceController::class, 'download'])->whereNumber('qrCode')->name('qr.download');
    Route::patch('qr/{qrCode}/deliver', [Officer\QrIssuanceController::class, 'deliver'])->whereNumber('qrCode')->name('qr.deliver');

    Route::get('visits', [Officer\VisitController::class, 'index'])->name('visits.index');
    Route::post('visits', [Officer\VisitController::class, 'store'])->name('visits.store');
    Route::post('visits/{visit}/complete', [Officer\VisitController::class, 'complete'])->name('visits.complete');
    Route::post('visits/{visit}/cancel', [Officer\VisitController::class, 'cancel'])->name('visits.cancel');

    Route::get('terminals', [Officer\TerminalRequestController::class, 'index'])->name('terminals.index');
    Route::post('terminals', [Officer\TerminalRequestController::class, 'store'])->name('terminals.store');

    Route::get('targets', [Officer\TargetController::class, 'index'])->name('targets.index');
    Route::get('support', [Officer\SupportController::class, 'index'])->name('support.index');
});
