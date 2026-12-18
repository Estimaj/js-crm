<?php

namespace App\Services\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Support\Collection;

/**
 * Removing, archiving and restoring Service categories, and the rows the Categorias page shows.
 * An unused category is removed; a used one is archived and keeps its Services and Appointments.
 * Whether a removal is allowed (no active Service holds the category) is checked by
 * `ServiceCategoryDeleteRequest`, and whether a restore is allowed (no active category with the same name)
 * by `ServiceCategoryRestoreRequest`, before this runs.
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

    /**
     * Whether any Service (archived or not) or Appointment (any status) holds this category.
     */
    private function isUsed(ServiceCategory $category): bool
    {
        return Service::withTrashed()->where('service_category_id', $category->id)->exists()
            || Appointment::withTrashed()->where('service_category_id', $category->id)->exists();
    }

    /**
     * Removes an unused category outright, archives a used one.
     *
     * @return bool true when the category was removed, false when it was archived
     */
    public function delete(ServiceCategory $category): bool
    {
        if ($this->isUsed($category)) {
            $category->delete();

            return false;
        }

        $category->forceDelete();

        return true;
    }

    public function restore(ServiceCategory $category): void
    {
        $category->restore();
    }
}
