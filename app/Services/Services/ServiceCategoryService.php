<?php

namespace App\Services\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\CategoryPalette;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creating, removing, archiving and restoring Service categories, and the rows the Categorias page shows.
 * A new category takes its colour here, from the palette, counting archived categories as used. No one chooses it, and
 * renaming or restoring leaves it alone. Every create goes through `create` or `assignColour`, so none saves without one.
 * An unused category is removed; a used one is archived and keeps its Services and Appointments.
 * A category that any active (not archived) Service holds is refused. The check and the remove or archive run in one
 * transaction that locks the category row. Saving a Service takes no lock on that row, so a Service saved while the
 * category is being archived can still land after it: this is the accepted risk. Closing it would mean locking the
 * category in the Service save path too. Whether a restore is allowed (no active category with the same name) is
 * checked by `ServiceCategoryRestoreRequest`, before this runs.
 */
final class ServiceCategoryService
{
    /**
     * Creates a category with the next colour of the palette.
     */
    public function create(string $name): ServiceCategory
    {
        $category = new ServiceCategory(['name' => $name]);
        $this->assignColour($category);
        $category->save();

        return $category;
    }

    /**
     * Gives an unsaved category the next colour of the palette: the first no category uses, archived ones included,
     * and once all are used the one the fewest use, ties to the earlier colour. A category that already has both
     * colours (a test setting them on purpose) keeps them.
     *
     * The read and the later save take no lock, so two categories created at the same moment can take the same
     * colour. This is the accepted risk, recorded in docs/tech-debt.md: the colour is cosmetic and the rule's next
     * create already prefers the least used one.
     */
    public function assignColour(ServiceCategory $category): void
    {
        if ($category->getAttribute('background_colour') !== null && $category->getAttribute('text_colour') !== null) {
            return;
        }

        $colour = CategoryPalette::next(
            ServiceCategory::query()->withTrashed()->pluck('background_colour')->all(),
        );

        $category->background_colour = $colour['background'];
        $category->text_colour = $colour['text'];
    }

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
     * Removes an unused category outright, archives a used one. Refused while an active Service holds it.
     *
     * @return bool true when the category was removed, false when it was archived
     *
     * @throws ValidationException on the `category` key, naming the category and the count of active Services
     */
    public function delete(ServiceCategory $category): bool
    {
        return DB::transaction(function () use ($category): bool {
            // Locked, so the check and the removal or archive see the same category.
            $locked = ServiceCategory::query()->lockForUpdate()->findOrFail($category->id);

            $active = $locked->services()->count();

            if ($active > 0) {
                throw ValidationException::withMessages(['category' => sprintf(
                    'Não é possível eliminar "%s": tem %d %s.',
                    $locked->name,
                    $active,
                    $active === 1 ? 'serviço ativo' : 'serviços ativos',
                )]);
            }

            if ($this->isUsed($locked)) {
                $locked->delete();

                return false;
            }

            $locked->forceDelete();

            return true;
        });
    }

    public function restore(ServiceCategory $category): void
    {
        $category->restore();
    }
}
