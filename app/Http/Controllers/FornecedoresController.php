<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierRequest;
use App\Models\Supplier;
use App\Services\Stock\SupplierFiguresService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FornecedoresController extends Controller
{
    public function __construct(private readonly SupplierFiguresService $figures) {}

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
        return Inertia::render('fornecedores/show', [
            'supplier' => $fornecedor->only(['id', 'name', 'phone', 'email', 'nif']),
            'purchases' => $this->figures->purchases($fornecedor),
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
