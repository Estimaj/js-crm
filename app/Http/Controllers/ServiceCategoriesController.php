<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceCategoryRequest;
use App\Http\Requests\ServiceCategoryRestoreRequest;
use App\Models\ServiceCategory;
use App\Services\Services\ServiceCategoryService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServiceCategoriesController extends Controller
{
    public function __construct(private readonly ServiceCategoryService $categories) {}

    public function index(): Response
    {
        return Inertia::render('service-categories/index', [
            'categories' => $this->categories->rows(),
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
        $this->categories->archive($category);

        return to_route('service-categories.index');
    }

    /**
     * Restores an archived category, unless an active one now has its name.
     */
    public function restore(ServiceCategoryRestoreRequest $request, ServiceCategory $category): RedirectResponse
    {
        $this->categories->restore($category);

        return to_route('service-categories.index');
    }
}
