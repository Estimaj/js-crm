<?php

use App\Http\Controllers\DefinicoesController;
use App\Http\Controllers\ProdutosController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');

    Route::resource('produtos', ProdutosController::class)
        ->parameters(['produtos' => 'produto'])
        ->except('show');

    Route::get('definicoes', [DefinicoesController::class, 'edit'])->name('definicoes.edit');
    Route::put('definicoes', [DefinicoesController::class, 'update'])->name('definicoes.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
