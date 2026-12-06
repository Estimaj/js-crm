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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServicesController extends Controller
{
    /**
     * The `category` filter narrows the list to one Service category. The
     * filter offers the active categories, plus archived ones that still hold
     * a listed Service, so every listed Service can be filtered to.
     */
    public function index(Request $request, ServiceFiguresService $figures): Response
    {
        $hourlyRate = Setting::current()->hourly_rate;
        $category = $request->integer('category') ?: null;

        $services = Service::query()
            ->with('serviceProducts.product')
            ->when($category, fn ($query, int $id) => $query->where('service_category_id', $id))
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service): array => $figures->row($service, $hourlyRate));

        return Inertia::render('services/index', [
            'services' => $services,
            'categories' => ServiceCategory::query()
                ->withTrashed()
                ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereHas('services'))
                ->orderBy('name')
                ->get(['id', 'name']),
            'category' => $category,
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
            'categories' => ServiceCategory::query()
                ->orderBy('name')
                ->get(['id', 'name']),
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
