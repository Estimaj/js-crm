<?php

namespace Database\Factories;

use App\Models\ServiceCategory;
use App\Services\Services\ServiceCategoryService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @extends Factory<ServiceCategory>
 */
class ServiceCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(2, true)];
    }

    /**
     * Gives each category its colour through `ServiceCategoryService`, one at a time and just before it is saved, so
     * that a batch of categories takes consecutive colours. A colour set in the factory's attributes is kept.
     *
     * @param  Collection<int, Model>  $results
     */
    protected function store(Collection $results): void
    {
        $categories = app(ServiceCategoryService::class);

        foreach ($results as $category) {
            if ($category instanceof ServiceCategory) {
                $categories->assignColour($category);
            }

            parent::store(collect([$category]));
        }
    }
}
