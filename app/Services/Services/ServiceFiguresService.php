<?php

namespace App\Services\Services;

use App\Models\Service;
use App\Support\Format;
use App\Support\Like;
use App\Support\Rounding;
use Illuminate\Support\Collection;

/**
 * The cost and estimated margin of a Service, as the Services page shows them.
 * Product cost stays on the models.
 */
final class ServiceFiguresService
{
    /**
     * The rows of the Services list by name, narrowed to one Service category when `$categoryId` is given, and to the
     * Services whose name contains `$search` (ignoring case) when it is not empty. The two combine.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(int $hourlyRate, ?int $categoryId, string $search): Collection
    {
        return Service::query()
            ->with(['serviceProducts.product', 'category'])
            ->when($categoryId, fn ($query, int $id) => $query->where('service_category_id', $id))
            ->when($search !== '', fn ($query) => $query->whereRaw("name LIKE ? ESCAPE '!'", [Like::contains($search)]))
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service): array => $this->row($service, $hourlyRate));
    }

    /**
     * Needs `serviceProducts.product` and `category` loaded. The category's name and its two stored colours go with
     * the row, so the page holds no palette of its own.
     *
     * @return array<string, mixed>
     */
    public function row(Service $service, int $hourlyRate): array
    {
        $category = $service->category;

        return [
            'id' => $service->id,
            'name' => $service->name,
            'category_name' => $category->name,
            'category_background' => $category->background_colour,
            'category_text' => $category->text_colour,
            'duration' => Format::duration($service->duration_minutes),
            'price' => Format::money($service->price),
            'cost' => Format::money($service->cost($hourlyRate)),
            'margin_percent' => $this->marginPercent($service, $hourlyRate),
            'uses_colour_formula' => $service->uses_colour_formula,
        ];
    }

    /**
     * Estimated margin as a share of the price; null for a free Service.
     */
    public function marginPercent(Service $service, int $hourlyRate): ?int
    {
        if ($service->price === 0) {
            return null;
        }

        return Rounding::halfUp($service->estimatedMargin($hourlyRate) / $service->price * 100);
    }
}
