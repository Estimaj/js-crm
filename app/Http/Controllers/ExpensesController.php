<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpenseRequest;
use App\Models\Expense;
use App\Services\Business\ExpensesService;
use Illuminate\Http\RedirectResponse;

/** Records an Expense from Financeiro (see the Expenses service). */
class ExpensesController extends Controller
{
    public function __construct(private readonly ExpensesService $expenses) {}

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $this->expenses->create($request->expenseAttributes());

        return back();
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $this->expenses->update($expense, $request->expenseAttributes());

        return back();
    }

    public function pay(Expense $expense): RedirectResponse
    {
        $this->expenses->markPaid($expense);

        return back();
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->expenses->delete($expense);

        return back();
    }
}
