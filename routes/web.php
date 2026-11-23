<?php

use App\Http\Controllers\DefinicoesController;
use App\Http\Controllers\ProdutosController;
use App\Http\Controllers\StockMovementsController;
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
    Route::get('produtos/{produto}', [ProdutosController::class, 'show'])->name('produtos.show');
    Route::post('produtos/{produto}/movimentos', [StockMovementsController::class, 'store'])->name('produtos.movimentos.store');
    Route::post('produtos/{produto}/movimentos/{movimento}/reverter', [StockMovementsController::class, 'reverse'])->name('produtos.movimentos.reverse');

    Route::get('definicoes', [DefinicoesController::class, 'edit'])->name('definicoes.edit');
    Route::put('definicoes', [DefinicoesController::class, 'update'])->name('definicoes.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
