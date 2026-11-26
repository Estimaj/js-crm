<?php

namespace App\Http\Controllers;

use App\Http\Requests\ObligationRequest;
use App\Models\Obligation;
use App\Services\Business\ObligationsService;
use Illuminate\Http\RedirectResponse;

/** Adds, edits, marks done and deletes an Obligation from Obrigações (see the Obligations service). */
class ObligationsController extends Controller
{
    public function __construct(private readonly ObligationsService $obligations) {}

    public function store(ObligationRequest $request): RedirectResponse
    {
        $this->obligations->create($request->obligationAttributes());

        return back();
    }

    public function update(ObligationRequest $request, Obligation $obligation): RedirectResponse
    {
        $this->obligations->update($obligation, $request->obligationAttributes());

        return back();
    }

    public function done(Obligation $obligation): RedirectResponse
    {
        $this->obligations->markDone($obligation);

        return back();
    }

    public function destroy(Obligation $obligation): RedirectResponse
    {
        $this->obligations->delete($obligation);

        return back();
    }
}
