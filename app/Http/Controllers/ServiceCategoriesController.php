<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceCategoryRequest;
use App\Models\ServiceCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ServiceCategoriesController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('service-categories/index', [
            'categories' => ServiceCategory::query()
                ->withTrashed()
                ->withCount('services')
                ->orderByRaw('deleted_at is not null')
                ->orderBy('name')
                ->get(['id', 'name', 'deleted_at'])
                ->map(fn (ServiceCategory $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'services_count' => $category->services_count,
                    'archived' => $category->trashed(),
                ]),
        ]);
    }

    public function store(ServiceCategoryRequest $request): RedirectResponse
    {
        ServiceCategory::query()->create(['name' => $request->categoryName()]);

        return to_route('service-categories.index');
    }

    public function update(ServiceCategoryRequest $request, ServiceCategory $category): RedirectResponse
    {
        $category->update(['name' => $request->categoryName()]);

        return to_route('service-categories.index');
    }

    /**
     * Archives the category: it leaves the Service form's select, its
     * Services and Appointments keep it.
     */
    public function destroy(ServiceCategory $category): RedirectResponse
    {
        $category->delete();

        return to_route('service-categories.index');
    }

    /**
     * Restores an archived category, unless an active one now has its name.
     */
    public function restore(ServiceCategory $category): RedirectResponse
    {
        if (ServiceCategory::query()->where('name', $category->name)->exists()) {
            throw ValidationException::withMessages(['name' => 'Já existe uma categoria com este nome.']);
        }

        $category->restore();

        return to_route('service-categories.index');
    }
}
