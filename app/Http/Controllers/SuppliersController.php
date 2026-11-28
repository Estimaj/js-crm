<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierRequest;
use App\Models\Supplier;
use App\Services\Stock\SupplierFiguresService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SuppliersController extends Controller
{
    public function __construct(private readonly SupplierFiguresService $figures) {}

    public function index(): Response
    {
        return Inertia::render('suppliers/index', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'phone', 'email', 'nif']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('suppliers/form', ['supplier' => null]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        Supplier::query()->create($request->supplierAttributes());

        return to_route('suppliers.index');
    }

    public function show(Supplier $supplier): Response
    {
        return Inertia::render('suppliers/show', [
            'supplier' => $supplier->only(['id', 'name', 'phone', 'email', 'nif']),
            'purchases' => $this->figures->purchases($supplier),
        ]);
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('suppliers/form', [
            'supplier' => $supplier->only(['id', 'name', 'phone', 'email', 'nif']),
        ]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->supplierAttributes());

        return to_route('suppliers.index');
    }

    /**
     * Archives the Supplier: it leaves the list, its Purchases stay.
     */
    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->delete();

        return to_route('suppliers.index');
    }
}
