<?php

namespace App\Http\Controllers;

use App\Enums\QuantityUnit;
use App\Http\Requests\ServiceRequest;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceProduct;
use App\Models\Setting;
use App\Services\Services\ServiceDeskService;
use App\Services\Services\ServiceFiguresService;
use App\Support\Format;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServicesController extends Controller
{
    /**
     * The `category` filter narrows the list to one active Service category: an
     * archived or unknown one shows every Service. The `search` filter keeps the
     * Services whose name contains the text, ignoring case. The two combine.
     */
    public function index(Request $request, ServiceFiguresService $figures): Response
    {
        $hourlyRate = Setting::current()->hourly_rate;
        $categories = $this->activeCategories();
        $requested = $request->integer('category');
        $category = $categories->contains('id', $requested) ? $requested : null;
        $search = trim($request->string('search')->toString());

        return Inertia::render('services/index', [
            'services' => $figures->rows($hourlyRate, $category, $search),
            'categories' => $categories,
            'category' => $category,
            'search' => $search,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('services/form', [
            'service' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(ServiceRequest $request, ServiceDeskService $desk): RedirectResponse
    {
        $desk->create($request->serviceAttributes(), $request->productAttributes());

        return to_route('services.index');
    }

    public function edit(Service $service): Response
    {
        $service->load('serviceProducts');

        return Inertia::render('services/form', [
            'service' => [
                'id' => $service->id,
                'service_category_id' => $service->service_category_id,
                'name' => $service->name,
                'description' => $service->description,
                'duration_minutes' => (string) $service->duration_minutes,
                'price' => Format::moneyInput($service->price),
                'uses_colour_formula' => $service->uses_colour_formula,
                'products' => $service->serviceProducts->map(fn (ServiceProduct $line) => [
                    'product_id' => $line->product_id,
                    'quantity' => Format::thousandthsToDecimal($line->quantity),
                ])->values(),
            ],
            ...$this->formOptions($service),
        ]);
    }

    public function update(ServiceRequest $request, Service $service, ServiceDeskService $desk): RedirectResponse
    {
        $desk->update($service, $request->serviceAttributes(), $request->productAttributes());

        return to_route('services.index');
    }

    /**
     * Archives the Service: it leaves the list and booking, its history stays.
     */
    public function destroy(Service $service): RedirectResponse
    {
        $service->delete();

        return to_route('services.index');
    }

    /**
     * The active Service categories by name, for the Service form's select and
     * the list filter.
     *
     * @return Collection<int, ServiceCategory>
     */
    private function activeCategories(): Collection
    {
        return ServiceCategory::query()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * What the editor needs to work out cost and margin live: the Hourly rate
     * and each Product's cost per unit, both in thousandths of a euro. A
     * Service keeps its own archived Products selectable.
     *
     * @return array<string, mixed>
     */
    private function formOptions(?Service $service = null): array
    {
        $productIds = $service?->serviceProducts->pluck('product_id')->all() ?? [];

        return [
            'hourly_rate' => Setting::current()->hourly_rate,
            'categories' => $this->activeCategories(),
            'products' => Product::query()
                ->selectable($productIds)
                ->orderBy('name')
                ->get()
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'unit' => QuantityUnit::from($product->unit)->label(),
                    'cost_per_unit' => $product->cost_per_unit,
                ]),
        ];
    }
}
