<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierRequest;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FornecedoresController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('fornecedores/index', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'phone', 'email', 'nif']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('fornecedores/form', ['supplier' => null]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        Supplier::query()->create($request->supplierAttributes());

        return to_route('fornecedores.index');
    }

    public function show(Supplier $fornecedor): Response
    {
        $purchases = $fornecedor->purchases()
            ->withSum('lines as total', 'total_paid')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Purchase $purchase) => [
                'id' => $purchase->id,
                'date' => Format::date($purchase->purchase_date),
                'status' => $purchase->status,
                'total' => Format::money((int) $purchase->total),
            ]);

        return Inertia::render('fornecedores/show', [
            'supplier' => $fornecedor->only(['id', 'name', 'phone', 'email', 'nif']),
            'purchases' => $purchases,
        ]);
    }

    public function edit(Supplier $fornecedor): Response
    {
        return Inertia::render('fornecedores/form', [
            'supplier' => $fornecedor->only(['id', 'name', 'phone', 'email', 'nif']),
        ]);
    }

    public function update(SupplierRequest $request, Supplier $fornecedor): RedirectResponse
    {
        $fornecedor->update($request->supplierAttributes());

        return to_route('fornecedores.index');
    }

    /**
     * Archives the Supplier: it leaves the list, its Purchases stay.
     */
    public function destroy(Supplier $fornecedor): RedirectResponse
    {
        $fornecedor->delete();

        return to_route('fornecedores.index');
    }
}
