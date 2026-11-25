<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpenseRequest;
use App\Services\Business\Expenses;
use Illuminate\Http\RedirectResponse;

/** Records an Expense from Financeiro (see the Expenses service). */
class ExpensesController extends Controller
{
    public function __construct(private readonly Expenses $expenses) {}

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $this->expenses->create($request->expenseAttributes());

        return back();
    }
}
