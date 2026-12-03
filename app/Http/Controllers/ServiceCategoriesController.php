<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceCategoryRequest;
use App\Models\ServiceCategory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServiceCategoriesController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('service-categories/index', [
            'categories' => ServiceCategory::query()->withCount('services')->orderBy('name')->get(['id', 'name']),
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
}
