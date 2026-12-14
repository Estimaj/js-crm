<?php

use App\Http\Controllers\AppointmentsController;
use App\Http\Controllers\ClientFilesController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpensesController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\ObligationsController;
use App\Http\Controllers\PaymentsController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\PurchasesController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ServiceCategoriesController;
use App\Http\Controllers\ServicesController;
use App\Http\Controllers\StockMovementsController;
use App\Http\Controllers\SuppliersController;
use App\Http\Controllers\TimeBlocksController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? to_route('dashboard')
    : to_route('login'))->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('appointments', [AppointmentsController::class, 'index'])->name('appointments.index');
    Route::post('appointments', [AppointmentsController::class, 'store'])->name('appointments.store');
    Route::put('appointments/{appointment}', [AppointmentsController::class, 'update'])->name('appointments.update');
    Route::post('appointments/{appointment}/status', [AppointmentsController::class, 'status'])->name('appointments.status');
    Route::post('appointments/{appointment}/payments', [PaymentsController::class, 'store'])->name('appointments.payments.store');
    Route::delete('appointments/{appointment}/payments/{payment}', [PaymentsController::class, 'destroy'])->name('appointments.payments.destroy');

    Route::post('appointments/time-blocks', [TimeBlocksController::class, 'store'])->name('appointments.time-blocks.store');
    Route::put('appointments/time-blocks/{timeBlock}', [TimeBlocksController::class, 'update'])->name('appointments.time-blocks.update');
    Route::delete('appointments/time-blocks/{timeBlock}', [TimeBlocksController::class, 'destroy'])->name('appointments.time-blocks.destroy');

    Route::post('clients/duplicate-check', [ClientsController::class, 'duplicateCheck'])->name('clients.duplicate-check');

    Route::resource('clients', ClientsController::class)
        ->except('show');
    // An archived Client's history page stays reachable: their history stays.
    Route::get('clients/{client}', [ClientsController::class, 'show'])->withTrashed()->name('clients.show');

    Route::post('clients/{client}/files', [ClientFilesController::class, 'store'])->name('clients.files.store');
    Route::get('clients/{client}/files/{file}', [ClientFilesController::class, 'show'])->name('clients.files.show');
    Route::delete('clients/{client}/files/{file}', [ClientFilesController::class, 'destroy'])->name('clients.files.destroy');

    Route::resource('products', ProductsController::class)
        ->except('show');
    Route::get('products/{product}', [ProductsController::class, 'show'])->name('products.show');
    Route::post('products/{product}/movements', [StockMovementsController::class, 'store'])->name('products.movements.store');
    Route::post('products/{product}/movements/{movement}/reverse', [StockMovementsController::class, 'reverse'])->name('products.movements.reverse');

    Route::resource('suppliers', SuppliersController::class);

    Route::resource('purchases', PurchasesController::class);
    Route::post('purchases/{purchase}/confirm', [PurchasesController::class, 'confirm'])->name('purchases.confirm');

    Route::resource('services', ServicesController::class)
        ->parameters(['services' => 'service'])
        ->except('show');

    Route::resource('service-categories', ServiceCategoriesController::class)
        ->parameters(['service-categories' => 'category'])
        ->only(['index', 'store', 'update', 'destroy']);
    Route::post('service-categories/{category}/restore', [ServiceCategoriesController::class, 'restore'])
        ->withTrashed()
        ->name('service-categories.restore');
    Route::post('service-categories/{category}/replace', [ServiceCategoriesController::class, 'replace'])
        ->name('service-categories.replace');

    Route::get('finance', FinanceController::class)->name('finance');
    Route::post('finance/expenses', [ExpensesController::class, 'store'])->name('finance.expenses.store');
    Route::put('finance/expenses/{expense}', [ExpensesController::class, 'update'])->name('finance.expenses.update');
    Route::post('finance/expenses/{expense}/pay', [ExpensesController::class, 'pay'])->name('finance.expenses.pay');
    Route::delete('finance/expenses/{expense}', [ExpensesController::class, 'destroy'])->name('finance.expenses.destroy');

    Route::get('obligations', [ObligationsController::class, 'index'])->name('obligations.index');
    Route::post('obligations', [ObligationsController::class, 'store'])->name('obligations.store');
    Route::put('obligations/{obligation}', [ObligationsController::class, 'update'])->name('obligations.update');
    Route::post('obligations/{obligation}/done', [ObligationsController::class, 'done'])->name('obligations.done');
    Route::delete('obligations/{obligation}', [ObligationsController::class, 'destroy'])->name('obligations.destroy');

    Route::get('reports', ReportsController::class)->name('reports');

    Route::get('configuration', [ConfigurationController::class, 'edit'])->name('configuration.edit');
    Route::put('configuration', [ConfigurationController::class, 'update'])->name('configuration.update');
    Route::put('configuration/client-hours', [ConfigurationController::class, 'updateClientHours'])->name('configuration.client-hours.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
