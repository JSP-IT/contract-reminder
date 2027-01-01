<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\BackchannelLogoutController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OidcController;
use App\Http\Controllers\Auth\SetupController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ContractActionController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractExportController;
use App\Http\Controllers\ContractInvoiceController;
use App\Http\Controllers\ContractTaskController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeadlineController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\SuiteBarController;
use App\Http\Controllers\TrackedDocumentController;
use Illuminate\Support\Facades\Route;

Route::post('/locale/{locale}', LocaleController::class)->name('locale')->whereIn('locale', ['fi', 'en']);

// Single sign-on (see config/oidc.php). Both answer 404 while it is off.
Route::middleware('throttle:sso')->group(function () {
    Route::get('/auth/oidc/login', [OidcController::class, 'login'])->name('oidc.login');
    Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
});
// The provider's server calls this: no session, cookies or CSRF token, and no limit by address, which is the same for everybody.
Route::post('/auth/oidc/backchannel-logout', BackchannelLogoutController::class)->name('oidc.backchannel-logout')->withoutMiddleware('web');

// The suite bar for the page's script (see App\Suite\SuiteBar). Signed out, both answer 204 instead of a redirect.
Route::get('/suite-bar', [SuiteBarController::class, 'show'])->name('suite-bar');
Route::post('/suite-bar/messages/{id}/dismiss', [SuiteBarController::class, 'dismiss'])->name('suite-bar.dismiss')
    ->where('id', '[1-9][0-9]{0,17}')->middleware('throttle:30,1');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/setup', [SetupController::class, 'show'])->name('setup');
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:setup');
});

Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/contracts/export', ContractExportController::class)->name('contracts.export');
    Route::resource('contracts', ContractController::class);
    Route::controller(ContractActionController::class)->prefix('/contracts/{contract}')->name('contracts.')->group(function () {
        Route::post('/notice', 'giveNotice')->name('notice');
        Route::post('/renew', 'renew')->name('renew');
        Route::post('/end', 'end')->name('end');
        Route::post('/reopen', 'reopen')->name('reopen');
        Route::post('/activate', 'activate')->name('activate');
        Route::post('/archive', 'archive')->name('archive');
        Route::post('/restore', 'restore')->name('restore');
    });
    // A deadline as a task in another suite app (SUITE_TASK_URLS); answers 404 while that is off.
    Route::post('/contracts/{contract}/tasks', [ContractTaskController::class, 'store'])->name('contracts.tasks.store')->middleware('throttle:30,1');
    // An invoice draft of a contract's payments in the suite app that makes invoices (SUITE_INVOICE_DRAFT_URL); answers
    // 404 while that is off.
    Route::post('/contracts/{contract}/invoice-drafts', [ContractInvoiceController::class, 'store'])->name('contracts.invoice-drafts.store')->middleware('throttle:30,1');
    // A document the contract requires, added to the suite app that tracks expiry (SUITE_DOCUMENTS_URL); answers 404
    // while that is off. Removing only takes the link off the contract.
    Route::post('/contracts/{contract}/tracked-documents', [TrackedDocumentController::class, 'store'])->name('contracts.tracked-documents.store')->middleware('throttle:30,1');
    Route::delete('/contracts/{contract}/tracked-documents/{trackedDocument}', [TrackedDocumentController::class, 'destroy'])
        ->name('contracts.tracked-documents.destroy')->scopeBindings();

    Route::get('/deadlines', DeadlineController::class)->name('deadlines');
    Route::get('/calendar', CalendarController::class)->name('calendar');
    Route::resource('partners', PartnerController::class);
    // The customer that the partner is in another suite app (SUITE_DIRECTORY_URL); linking answers 404 while that is off.
    Route::get('/partners/{partner}/link', [PartnerController::class, 'link'])->name('partners.link');
    Route::put('/partners/{partner}/link', [PartnerController::class, 'storeLink'])->name('partners.link.store')->middleware('throttle:30,1');
    Route::delete('/partners/{partner}/link', [PartnerController::class, 'destroyLink'])->name('partners.link.destroy');

    Route::get('/account', [AccountController::class, 'edit'])->name('account');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');

    Route::middleware('can:admin')->prefix('/admin')->group(function () {
        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/test-email', [SettingsController::class, 'testEmail'])->name('settings.test-email')->middleware('throttle:3,1');
    });
});
