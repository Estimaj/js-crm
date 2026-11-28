<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Stock\PurchaseDeskService;
use App\Support\CalendarRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Nine Purchases on business days of the current month, one per Supplier.
 * Those dated before the cutoff are confirmed through PurchaseDeskService,
 * which creates the inbound Stock movements; the rest stay under review and
 * add nothing. Stock is never set directly (ADR 0003).
 *
 * The first three Purchases stock every Product in generous quantities, so the
 * stock the completed visits use is already on hand. The other six are
 * top-ups. Quantities and money are in thousandths (ADR 0002).
 * Needs the Products and Suppliers seeders and the testing login. Called by DemoSeeder.
 */
class PurchasesDemoSeeder extends Seeder
{
    /** Packages bought of each Product in the three stocking Purchases. */
    private const STOCKING_PACKAGES = 20;

    private const TOP_UP_PACKAGES = 5;

    private const STOCKING_PURCHASES = 3;

    /** @var list<list<string>> Product names in each top-up Purchase. */
    private const TOP_UPS = [
        ['Champô Nutritivo', 'Condicionador Hidratante', 'Máscara Reparadora'],
        ['Coloração 6.0 Louro Escuro', 'Oxidante 20 Volumes', 'Descolorante em Pó'],
        ['Laca Fixação Forte', 'Mousse Volumizadora', 'Tratamento de Queratina'],
        ['Oxidante 30 Volumes', 'Oxidante 40 Volumes', 'Luvas de Nitrilo'],
        ['Champô Anticaspa', 'Coloração 7.0 Louro', 'Papel de Alumínio para Madeixas'],
        ['Coloração 5.0 Castanho Claro', 'Coloração 1.0 Preto', 'Coloração 8.1 Louro Claro Acinzentado'],
    ];

    public function run(): void
    {
        $desk = app(PurchaseDeskService::class);
        $calendar = CalendarRules::runningOn();
        $days = $this->businessDaysOfMonth($calendar);
        $suppliers = Supplier::orderBy('id')->get();
        $products = Product::orderBy('id')->get()->keyBy('name');
        $by = User::where('email', 'test@example.com')->firstOrFail();

        $stocking = $products->values()->chunk((int) ceil($products->count() / self::STOCKING_PURCHASES));

        foreach ($suppliers as $index => $supplier) {
            $lines = $index < self::STOCKING_PURCHASES
                ? $stocking[$index]->map(fn (Product $product) => $this->line($product, self::STOCKING_PACKAGES))
                : collect(self::TOP_UPS[$index - self::STOCKING_PURCHASES])
                    ->map(fn (string $name) => $this->line($products[$name], self::TOP_UP_PACKAGES));

            $date = $this->dateFor($index, $suppliers->count(), $days, $calendar);

            $purchase = $desk->create([
                'supplier_id' => $supplier->id,
                'purchase_date' => $date,
                'vat_rate' => $index % 3 === 2 ? 0 : 23,
            ], $lines->values()->all());

            if ($calendar->isBeforeCutoff($date)) {
                $desk->confirm($purchase, $by);
            }
        }
    }

    /**
     * Top-ups spread over the month. The stocking Purchases use the earliest
     * business days, kept before the cutoff whenever one exists, so they are
     * confirmed even when the seeder runs early in the month.
     *
     * @param  list<CarbonImmutable>  $days
     */
    private function dateFor(int $index, int $count, array $days, CalendarRules $calendar): CarbonImmutable
    {
        if ($index < self::STOCKING_PURCHASES) {
            $past = array_values(array_filter($days, fn (CarbonImmutable $day) => $calendar->isBeforeCutoff($day)));

            if ($past !== []) {
                return $past[min($index, count($past) - 1)];
            }
        }

        return $days[intdiv($index * count($days), $count)];
    }

    /**
     * @return array<string, int>
     */
    private function line(Product $product, int $packages): array
    {
        return [
            'product_id' => $product->id,
            'units_received' => $packages * $product->content_quantity,
            'total_paid' => $packages * $product->total_cost,
        ];
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function businessDaysOfMonth(CalendarRules $calendar): array
    {
        $day = $calendar->cutoff()->startOfMonth();
        $end = $calendar->cutoff()->endOfMonth();
        $days = [];

        for (; $day <= $end; $day = $day->addDay()) {
            if ($calendar->isBusinessDay($day)) {
                $days[] = $day;
            }
        }

        return $days;
    }
}
