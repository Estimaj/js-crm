<?php

namespace App\Http\Controllers;

use App\Http\Requests\ObligationDeleteRequest;
use App\Http\Requests\ObligationDoneRequest;
use App\Http\Requests\ObligationRequest;
use App\Models\Obligation;
use App\Services\Business\ObligationsService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assembles the Obligations page (the Obligation list and its three cards) and adds, edits, marks done
 * and deletes an Obligation (see the Obligations service).
 */
class ObligationsController extends Controller
{
    public function __construct(private readonly ObligationsService $obligations) {}

    public function index(): Response
    {
        $summary = $this->obligations->summary();

        return Inertia::render('obligations', [
            'cards' => [
                'todo_count' => $summary['todo_count'],
                'next_due' => $summary['next_due'] === null ? '—' : Format::date(now()->parse($summary['next_due'])),
                'todo_amount' => Format::money($summary['todo_amount']),
            ],
            'obligations' => array_map(fn (Obligation $obligation) => [
                'id' => $obligation->id,
                'type' => $obligation->type->label(),
                'type_value' => $obligation->type->value,
                'description' => $obligation->description,
                'due_date' => Format::date($obligation->due_date),
                'due_date_value' => $obligation->due_date->toDateString(),
                'amount' => $obligation->amount === null ? 'a confirmar' : Format::money($obligation->amount),
                'amount_input' => $obligation->amount === null ? '' : Format::moneyInput($obligation->amount),
                'has_expense' => $obligation->expense_id !== null,
                'expense_status' => $obligation->expense?->status->value,
                'status' => $obligation->status->value,
                'status_label' => $obligation->status->label(),
                'tone' => $this->obligations->tone($obligation)->value,
            ], $this->obligations->ordered()),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(ObligationRequest $request): RedirectResponse
    {
        $this->obligations->create($request->obligationAttributes(), $request->linkedExpenseAttributes());

        return back();
    }

    public function update(ObligationRequest $request, Obligation $obligation): RedirectResponse
    {
        $this->obligations->update($obligation, $request->obligationAttributes(), $request->linkedExpenseAttributes(), $request->deleteExpense());

        return back();
    }

    public function done(ObligationDoneRequest $request, Obligation $obligation): RedirectResponse
    {
        $this->obligations->markDone($obligation, $request->linkedExpenseAttributes());

        return back();
    }

    public function destroy(ObligationDeleteRequest $request, Obligation $obligation): RedirectResponse
    {
        $this->obligations->delete($obligation, $request->deleteExpense());

        return back();
    }
}
