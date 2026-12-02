<?php

namespace App\Services\Services;

use App\Models\ServiceCategory;
use Illuminate\Support\Collection;

/**
 * Archiving and restoring Service categories, and the rows the Categorias page shows.
 * An archived category keeps its Services and Appointments. Whether a restore
 * is allowed (no active category with the same name) is checked by
 * `ServiceCategoryRestoreRequest` before this runs.
 */
final class ServiceCategoryService
{
    /**
     * Active categories first, then archived ones, each by name.
     *
     * @return Collection<int, array{id: int, name: string, services_count: int, archived: bool}>
     */
    public function rows(): Collection
    {
        return ServiceCategory::query()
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
            ]);
    }

    public function archive(ServiceCategory $category): void
    {
        $category->delete();
    }

    public function restore(ServiceCategory $category): void
    {
        $category->restore();
    }
}
