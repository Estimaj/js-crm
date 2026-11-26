<?php

namespace App\Services\Services;

use App\Models\Service;
use Illuminate\Support\Facades\DB;

/**
 * Saving a Service together with its Products, in one transaction.
 */
final class ServiceDeskService
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, int>>  $products
     */
    public function create(array $attributes, array $products): Service
    {
        return DB::transaction(function () use ($attributes, $products): Service {
            $service = Service::query()->create($attributes);
            $service->serviceProducts()->createMany($products);

            return $service;
        });
    }

    /**
     * Replaces the Service's fields and its Products.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, int>>  $products
     */
    public function update(Service $service, array $attributes, array $products): void
    {
        DB::transaction(function () use ($service, $attributes, $products): void {
            $service->update($attributes);
            $service->serviceProducts()->delete();
            $service->serviceProducts()->createMany($products);
        });
    }
}
