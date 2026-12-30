<?php

use App\Http\Controllers\Api\SuiteAgendaController;
use App\Http\Controllers\Api\SuiteCashflowController;
use App\Http\Controllers\Api\SuiteContractDraftController;
use App\Http\Controllers\Api\SuiteCustomerRecordsController;
use App\Http\Controllers\Api\SuiteDemoController;
use App\Http\Controllers\Api\SuiteDirectoryController;
use App\Http\Controllers\Api\SuiteFeedController;
use App\Http\Controllers\Api\SuiteNotificationsController;
use App\Http\Controllers\Api\SuiteSummaryController;
use App\Http\Controllers\Api\SuiteTransferController;
use Illuminate\Support\Facades\Route;

// Stateless: no session, cookies or CSRF token. The caller authenticates with a bearer access token.
Route::get('/suite/summary', SuiteSummaryController::class)->name('suite.summary');
Route::get('/suite/feed', SuiteFeedController::class)->name('suite.feed');
Route::get('/suite/agenda', SuiteAgendaController::class)->name('suite.agenda');
Route::get('/suite/notifications', SuiteNotificationsController::class)->name('suite.notifications');
Route::get('/suite/demo', [SuiteDemoController::class, 'show'])->name('suite.demo');
Route::post('/suite/demo', [SuiteDemoController::class, 'store']);
Route::delete('/suite/demo', [SuiteDemoController::class, 'destroy']);
Route::put('/suite/demo/links', [SuiteDemoController::class, 'links'])->name('suite.demo.links');
// Moving to another suite installation. The import takes a large body (see docker/apache.conf).
Route::get('/suite/export', [SuiteTransferController::class, 'export'])->name('suite.export');
Route::get('/suite/import', [SuiteTransferController::class, 'status'])->name('suite.import');
Route::post('/suite/import', [SuiteTransferController::class, 'import']);
// Contract drafts from other suite apps, such as an accepted quotation in Quotation Calculator.
Route::post('/suite/contract-drafts', [SuiteContractDraftController::class, 'store'])->name('suite.contract-drafts');
// The partners, for other suite apps to fill in their own forms, such as a new customer in Quotation Calculator.
Route::get('/suite/directory', SuiteDirectoryController::class)->name('suite.directory');
// The payments of the contracts' values, for the forecast of Cashflow Planner.
Route::get('/suite/cashflow', SuiteCashflowController::class)->name('suite.cashflow');
// The contracts of a customer, for the customer's page in Customer Management.
Route::get('/suite/customer-records', SuiteCustomerRecordsController::class)->name('suite.customer-records');
