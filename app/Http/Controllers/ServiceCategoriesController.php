<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceCategoryReplaceRequest;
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
     * Removes an unused category; a used one is archived instead (its Services
     * and Appointments keep it) and the page says so.
     */
    public function destroy(ServiceCategory $category): RedirectResponse
    {
        $removed = $this->categories->delete($category);

        return to_route('service-categories.index')->with('notice', $removed
            ? 'Categoria eliminada.'
            : 'A categoria já foi usada, por isso foi arquivada em vez de eliminada.');
    }

    /**
     * Restores an archived category, unless an active one now has its name.
     */
    public function restore(ServiceCategoryRestoreRequest $request, ServiceCategory $category): RedirectResponse
    {
        $this->categories->restore($category);

        return to_route('service-categories.index');
    }

    /**
     * Moves every Service of this category (archived ones too) to another
     * active category. Appointments keep the category they were booked with.
     */
    public function replace(ServiceCategoryReplaceRequest $request, ServiceCategory $category): RedirectResponse
    {
        $target = $request->target();
        $moved = $this->categories->replace($category, $target);

        return to_route('service-categories.index')->with('notice', sprintf(
            '%d %s para "%s".',
            $moved,
            $moved === 1 ? 'serviço movido' : 'serviços movidos',
            $target->name,
        ));
    }
}
