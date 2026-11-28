<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\ClientesController;
use App\Http\Controllers\ClientFilesController;
use App\Http\Controllers\ComprasController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DefinicoesController;
use App\Http\Controllers\ExpensesController;
use App\Http\Controllers\FinanceiroController;
use App\Http\Controllers\FornecedoresController;
use App\Http\Controllers\ObligationsController;
use App\Http\Controllers\ObrigacoesController;
use App\Http\Controllers\PaymentsController;
use App\Http\Controllers\ProdutosController;
use App\Http\Controllers\RelatoriosController;
use App\Http\Controllers\ServicosController;
use App\Http\Controllers\StockMovementsController;
use App\Http\Controllers\TimeBlocksController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? to_route('dashboard')
    : to_route('login'))->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('agenda', [AgendaController::class, 'index'])->name('agenda.index');
    Route::post('agenda', [AgendaController::class, 'store'])->name('agenda.store');
    Route::put('agenda/{marcacao}', [AgendaController::class, 'update'])->name('agenda.update');
    Route::post('agenda/{marcacao}/estado', [AgendaController::class, 'status'])->name('agenda.status');
    Route::post('agenda/{marcacao}/pagamentos', [PaymentsController::class, 'store'])->name('agenda.pagamentos.store');
    Route::delete('agenda/{marcacao}/pagamentos/{pagamento}', [PaymentsController::class, 'destroy'])->name('agenda.pagamentos.destroy');

    Route::post('agenda/bloqueios', [TimeBlocksController::class, 'store'])->name('agenda.bloqueios.store');
    Route::put('agenda/bloqueios/{bloqueio}', [TimeBlocksController::class, 'update'])->name('agenda.bloqueios.update');
    Route::delete('agenda/bloqueios/{bloqueio}', [TimeBlocksController::class, 'destroy'])->name('agenda.bloqueios.destroy');

    Route::resource('clientes', ClientesController::class)
        ->parameters(['clientes' => 'cliente'])
        ->except('show');
    // An archived Client's Ficha stays reachable: their history stays.
    Route::get('clientes/{cliente}', [ClientesController::class, 'show'])->withTrashed()->name('clientes.show');

    Route::post('clientes/{cliente}/ficheiros', [ClientFilesController::class, 'store'])->name('clientes.ficheiros.store');
    Route::get('clientes/{cliente}/ficheiros/{ficheiro}', [ClientFilesController::class, 'show'])->name('clientes.ficheiros.show');
    Route::delete('clientes/{cliente}/ficheiros/{ficheiro}', [ClientFilesController::class, 'destroy'])->name('clientes.ficheiros.destroy');

    Route::resource('produtos', ProdutosController::class)
        ->parameters(['produtos' => 'produto'])
        ->except('show');
    Route::get('produtos/{produto}', [ProdutosController::class, 'show'])->name('produtos.show');
    Route::post('produtos/{produto}/movimentos', [StockMovementsController::class, 'store'])->name('produtos.movimentos.store');
    Route::post('produtos/{produto}/movimentos/{movimento}/reverter', [StockMovementsController::class, 'reverse'])->name('produtos.movimentos.reverse');

    Route::resource('fornecedores', FornecedoresController::class)
        ->parameters(['fornecedores' => 'fornecedor']);

    Route::resource('compras', ComprasController::class)
        ->parameters(['compras' => 'compra']);
    Route::post('compras/{compra}/confirmar', [ComprasController::class, 'confirm'])->name('compras.confirm');

    Route::resource('servicos', ServicosController::class)
        ->parameters(['servicos' => 'servico'])
        ->except('show');

    Route::get('financeiro', FinanceiroController::class)->name('financeiro');
    Route::post('financeiro/despesas', [ExpensesController::class, 'store'])->name('financeiro.despesas.store');
    Route::put('financeiro/despesas/{expense}', [ExpensesController::class, 'update'])->name('financeiro.despesas.update');
    Route::post('financeiro/despesas/{expense}/pagar', [ExpensesController::class, 'pay'])->name('financeiro.despesas.pay');
    Route::delete('financeiro/despesas/{expense}', [ExpensesController::class, 'destroy'])->name('financeiro.despesas.destroy');

    Route::get('obrigacoes', ObrigacoesController::class)->name('obrigacoes');
    Route::post('obrigacoes', [ObligationsController::class, 'store'])->name('obrigacoes.store');
    Route::put('obrigacoes/{obligation}', [ObligationsController::class, 'update'])->name('obrigacoes.update');
    Route::post('obrigacoes/{obligation}/tratar', [ObligationsController::class, 'done'])->name('obrigacoes.done');
    Route::delete('obrigacoes/{obligation}', [ObligationsController::class, 'destroy'])->name('obrigacoes.destroy');

    Route::get('relatorios', RelatoriosController::class)->name('relatorios');

    Route::get('definicoes', [DefinicoesController::class, 'edit'])->name('definicoes.edit');
    Route::put('definicoes', [DefinicoesController::class, 'update'])->name('definicoes.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
