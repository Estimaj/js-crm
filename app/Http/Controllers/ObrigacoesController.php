<?php

namespace App\Http\Controllers;

use App\Models\Obligation;
use App\Services\Business\ObligationsService;
use App\Support\Format;
use Inertia\Inertia;
use Inertia\Response;

/** Assembles the Obrigações page: the Obligation list and its three cards, from the Obligations service. */
class ObrigacoesController extends Controller
{
    public function __invoke(ObligationsService $obligations): Response
    {
        $summary = $obligations->summary();

        return Inertia::render('obrigacoes', [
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
                'status' => $obligation->status->value,
                'status_label' => $obligation->status->label(),
                'tone' => $obligations->tone($obligation)->value,
            ], $obligations->ordered()),
            'today' => now()->toDateString(),
        ]);
    }
}
