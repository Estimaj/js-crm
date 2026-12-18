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
     * Refuses a category with active Services. Otherwise removes an unused category; one that only archived
     * Services or Appointments hold is archived instead (they keep it) and the page says so.
     */
    public function destroy(ServiceCategory $category): RedirectResponse
    {
        $active = $this->categories->activeServiceCount($category);

        if ($active > 0) {
            return to_route('service-categories.index')->withErrors([
                'category' => sprintf('Não é possível eliminar "%s": tem %d %s.', $category->name, $active, $active === 1 ? 'serviço ativo' : 'serviços ativos'),
            ]);
        }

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
}
