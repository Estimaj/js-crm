<?php

namespace App\Http\Controllers;

use App\Enums\QuantityUnit;
use App\Http\Requests\ServiceRequest;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceProduct;
use App\Models\Setting;
use App\Services\Services\ServiceDeskService;
use App\Services\Services\ServiceFiguresService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServicosController extends Controller
{
    public function index(ServiceFiguresService $figures): Response
    {
        $hourlyRate = Setting::current()->hourly_rate;

        $services = Service::query()
            ->with('serviceProducts.product')
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service): array => $figures->row($service, $hourlyRate));

        return Inertia::render('servicos/index', ['services' => $services]);
    }

    public function create(): Response
    {
        return Inertia::render('servicos/form', [
            'service' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(ServiceRequest $request, ServiceDeskService $desk): RedirectResponse
    {
        $desk->create($request->serviceAttributes(), $request->productAttributes());

        return to_route('servicos.index');
    }

    public function edit(Service $servico): Response
    {
        $servico->load('serviceProducts');

        return Inertia::render('servicos/form', [
            'service' => [
                'id' => $servico->id,
                'name' => $servico->name,
                'duration_minutes' => (string) $servico->duration_minutes,
                'price' => Format::moneyInput($servico->price),
                'uses_colour_formula' => $servico->uses_colour_formula,
                'products' => $servico->serviceProducts->map(fn (ServiceProduct $line) => [
                    'product_id' => $line->product_id,
                    'quantity' => Format::thousandthsToDecimal($line->quantity),
                ])->values(),
            ],
            ...$this->formOptions($servico),
        ]);
    }

    public function update(ServiceRequest $request, Service $servico, ServiceDeskService $desk): RedirectResponse
    {
        $desk->update($servico, $request->serviceAttributes(), $request->productAttributes());

        return to_route('servicos.index');
    }

    /**
     * Archives the Service: it leaves the list and booking, its history stays.
     */
    public function destroy(Service $servico): RedirectResponse
    {
        $servico->delete();

        return to_route('servicos.index');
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
