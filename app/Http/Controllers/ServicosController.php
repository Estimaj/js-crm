<?php

namespace App\Http\Controllers;

use App\Enums\QuantityUnit;
use App\Http\Requests\ServiceRequest;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceProduct;
use App\Models\Setting;
use App\Support\Format;
use App\Support\Rounding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ServicosController extends Controller
{
    public function index(): Response
    {
        $hourlyRate = Setting::current()->hourly_rate;

        $services = Service::query()
            ->with('serviceProducts.product')
            ->orderBy('name')
            ->get()
            ->map(function (Service $service) use ($hourlyRate): array {
                $cost = $service->cost($hourlyRate);
                $margin = $service->price - $cost;

                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'duration' => Format::duration($service->duration_minutes),
                    'price' => Format::money($service->price),
                    'cost' => Format::money($cost),
                    // Estimated margin as a share of the price; null for a free Service.
                    'margin_percent' => $service->price === 0 ? null : Rounding::halfUp($margin / $service->price * 100),
                    'uses_colour_formula' => $service->uses_colour_formula,
                ];
            });

        return Inertia::render('servicos/index', ['services' => $services]);
    }

    public function create(): Response
    {
        return Inertia::render('servicos/form', [
            'service' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $service = Service::query()->create($request->serviceAttributes());
            $service->serviceProducts()->createMany($request->productAttributes());
        });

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

    public function update(ServiceRequest $request, Service $servico): RedirectResponse
    {
        DB::transaction(function () use ($request, $servico): void {
            $servico->update($request->serviceAttributes());
            $servico->serviceProducts()->delete();
            $servico->serviceProducts()->createMany($request->productAttributes());
        });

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
                ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereIn('id', $productIds))
                ->withTrashed()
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
