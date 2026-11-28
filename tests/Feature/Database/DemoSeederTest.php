<?php

namespace Tests\Feature\Database;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientFile;
use App\Models\Expense;
use App\Models\Obligation;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Service;
use App\Models\ServiceProduct;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\TimeBlock;
use App\Models\User;
use App\Support\CalendarRules;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\TestingLoginSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function demoEnvironments(): array
    {
        return ['testing' => ['testing'], 'local' => ['local']];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherEnvironments(): array
    {
        return ['production' => ['production'], 'staging' => ['staging']];
    }

    #[DataProvider('demoEnvironments')]
    public function test_it_creates_thirty_clients(string $environment)
    {
        $this->app['env'] = $environment;

        (new DemoSeeder)->run();

        $this->assertSame(30, Client::count());
    }

    #[DataProvider('otherEnvironments')]
    public function test_it_creates_nothing_elsewhere(string $environment)
    {
        $this->app['env'] = $environment;

        (new DemoSeeder)->run();

        $this->assertSame(0, Client::count());
        $this->assertSame(0, Product::count());
        $this->assertSame(0, Supplier::count());
        $this->assertSame(0, User::count());
    }

    #[DataProvider('otherEnvironments')]
    public function test_the_testing_login_is_not_created_elsewhere(string $environment)
    {
        $this->app['env'] = $environment;

        (new TestingLoginSeeder)->run();

        $this->assertSame(0, User::count());
    }

    public function test_it_creates_nothing_when_a_client_exists()
    {
        Client::factory()->create(['name' => 'Ana Existente']);

        (new DemoSeeder)->run();

        $this->assertSame(1, Client::count());
    }

    public function test_it_creates_the_testing_login_once()
    {
        (new DemoSeeder)->run();
        (new DemoSeeder)->run();

        $this->assertSame(1, User::where('email', 'test@example.com')->count());
        $this->assertSame(30, Client::count());
    }

    public function test_it_gives_the_same_names_on_every_run()
    {
        (new DemoSeeder)->run();
        $first = Client::orderBy('id')->pluck('name')->all();

        Payment::query()->forceDelete();
        StockMovement::query()->delete();
        TimeBlock::query()->delete();
        Appointment::query()->forceDelete();
        PurchaseLine::query()->delete();
        Purchase::query()->forceDelete();
        ServiceProduct::query()->delete();
        Service::query()->forceDelete();
        Product::query()->forceDelete();
        Supplier::query()->forceDelete();
        ClientFile::query()->forceDelete();
        Client::query()->forceDelete();
        (new DemoSeeder)->run();
        $second = Client::orderBy('id')->pluck('name')->all();

        $this->assertSame($first, $second);
    }

    public function test_it_restores_the_default_name_generator()
    {
        $locale = config('app.faker_locale');

        (new DemoSeeder)->run();

        $this->assertSame($locale, config('app.faker_locale'));
        $this->assertNotSame('pt_PT', config('app.faker_locale'));
    }

    public function test_it_creates_nine_client_files_with_their_pdfs()
    {
        (new DemoSeeder)->run();

        $files = ClientFile::all();
        $this->assertCount(9, $files);
        $this->assertCount(9, $files->pluck('client_id')->unique());

        foreach ($files as $file) {
            Storage::disk('local')->assertExists($file->storage_path);
            $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($file->storage_path));
            $this->assertSame(Storage::disk('local')->size($file->storage_path), $file->size_bytes);
        }
    }

    public function test_a_demo_file_opens_from_the_client()
    {
        (new DemoSeeder)->run();
        $file = ClientFile::query()->orderBy('id')->firstOrFail();

        $this->actingAs(User::where('email', 'test@example.com')->firstOrFail())
            ->get('/clients/'.$file->client_id.'/files/'.$file->id)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_it_creates_eighteen_products_with_a_cost()
    {
        (new DemoSeeder)->run();

        $products = Product::withStock()->get();
        $this->assertCount(18, $products);
        $this->assertCount(18, $products->pluck('name')->unique());

        foreach ($products as $product) {
            $this->assertGreaterThan(0, $product->total_cost);
            $this->assertGreaterThan(0, $product->content_quantity);
        }
    }

    public function test_it_creates_nine_suppliers()
    {
        (new DemoSeeder)->run();

        $this->assertSame(9, Supplier::count());
        $this->assertCount(9, Supplier::pluck('nif')->unique());
    }

    public function test_it_creates_eighteen_services_with_prices_and_products()
    {
        (new DemoSeeder)->run();

        $services = Service::with('serviceProducts')->get();
        $this->assertCount(18, $services);
        $this->assertCount(18, $services->pluck('name')->unique());
        $this->assertTrue($services->contains('uses_colour_formula', true));
        $this->assertTrue($services->contains('uses_colour_formula', false));

        foreach ($services as $service) {
            $this->assertGreaterThan(0, $service->price);
            $this->assertGreaterThan(0, $service->duration_minutes);
            $this->assertNotEmpty($service->serviceProducts);
            $this->assertCount(
                $service->serviceProducts->count(),
                $service->serviceProducts->pluck('product_id')->unique(),
            );
        }
    }

    public function test_running_the_demo_again_creates_no_services()
    {
        (new DemoSeeder)->run();
        $products = ServiceProduct::count();

        (new DemoSeeder)->run();

        $this->assertSame(18, Service::count());
        $this->assertSame($products, ServiceProduct::count());
    }

    public function test_it_creates_nine_purchases_confirmed_before_the_cutoff()
    {
        Carbon::setTestNow('2026-11-18 10:00:00');

        (new DemoSeeder)->run();

        $purchases = Purchase::with('lines')->get();
        $this->assertCount(9, $purchases);

        foreach ($purchases as $purchase) {
            $this->assertSame('2026-11', $purchase->purchase_date->format('Y-m'));
            $this->assertNotEmpty($purchase->lines);
            $this->assertSame(
                $purchase->purchase_date->toDateString() < '2026-11-18',
                $purchase->isConfirmed(),
            );
        }

        $this->assertTrue($purchases->contains(fn (Purchase $p) => $p->isConfirmed()));
        $this->assertTrue($purchases->contains(fn (Purchase $p) => ! $p->isConfirmed()));
    }

    public function test_only_confirmed_purchases_add_stock_and_it_matches_the_ledger()
    {
        Carbon::setTestNow('2026-11-18 10:00:00');

        (new DemoSeeder)->run();

        $lines = Purchase::confirmed()->with('lines')->get()->flatMap->lines;
        $this->assertGreaterThan(0, $lines->count());
        $inbound = StockMovement::where('type', 'inbound');
        $this->assertSame($lines->count(), $inbound->count());
        $this->assertSame((int) $lines->sum('units_received'), (int) $inbound->sum('quantity'));

        foreach (Product::withStock()->get() as $product) {
            $this->assertSame(
                (int) StockMovement::where('product_id', $product->id)->sum('quantity'),
                (int) $product->stock,
            );
        }
    }

    public function test_the_early_purchases_stock_every_product_for_the_visits()
    {
        Carbon::setTestNow('2026-11-18 10:00:00');

        (new DemoSeeder)->run();

        foreach (Product::withStock()->get() as $product) {
            $this->assertGreaterThanOrEqual(10 * $product->content_quantity, (int) $product->stock);
        }
    }

    public function test_the_stocking_purchases_are_confirmed_even_early_in_the_month()
    {
        Carbon::setTestNow('2026-11-04 10:00:00');

        (new DemoSeeder)->run();

        foreach (Product::withStock()->get() as $product) {
            $this->assertGreaterThanOrEqual(10 * $product->content_quantity, (int) $product->stock);
        }
    }

    /** @return array<string, array{string}> */
    public static function runDates(): array
    {
        return [
            'mid month' => ['2026-11-18 10:00:00'],
            'early in the month' => ['2026-11-04 10:00:00'],
            'first business day' => ['2026-12-02 10:00:00'],
            'end of a short month' => ['2026-02-27 10:00:00'],
        ];
    }

    #[DataProvider('runDates')]
    public function test_it_creates_sixty_appointments_on_business_days_by_the_testing_login(string $now)
    {
        Carbon::setTestNow($now);
        $calendar = CalendarRules::runningOn();

        (new DemoSeeder)->run();

        $appointments = Appointment::with('user')->get();
        $this->assertCount(60, $appointments);

        foreach ($appointments as $appointment) {
            $this->assertTrue($calendar->isBusinessDay($appointment->starts_at));
            $this->assertSame(Carbon::now()->format('Y-m'), $appointment->starts_at->format('Y-m'));
            $this->assertSame('test@example.com', $appointment->user->email);

            if ($calendar->isBeforeCutoff($appointment->starts_at)) {
                $this->assertContains($appointment->status, ['completed', 'cancelled', 'no_show']);
            } else {
                $this->assertContains($appointment->status, ['pending', 'confirmed']);
            }
        }

        $completed = Appointment::completed()->pluck('id');
        $this->assertSame(0, StockMovement::where('type', 'outbound')->whereNotIn('appointment_id', $completed)->count());

        foreach (Product::withStock()->get() as $product) {
            $this->assertGreaterThanOrEqual(0, (int) $product->stock);
        }

        $blocks = TimeBlock::all();
        $this->assertCount(3, $blocks);

        foreach ($blocks as $block) {
            $this->assertTrue($calendar->isBusinessDay($block->starts_at));
            $this->assertSame(Carbon::now()->format('Y-m'), $block->starts_at->format('Y-m'));
        }

        $spans = $appointments->map(fn ($a) => [$a->starts_at, $a->ends_at])
            ->concat($blocks->map(fn ($b) => [$b->starts_at, $b->ends_at]))
            ->sortBy(fn ($span) => $span[0]->timestamp)->values();

        foreach ($spans->slice(1) as $i => $span) {
            $this->assertGreaterThanOrEqual($spans[$i - 1][1]->timestamp, $span[0]->timestamp);
        }
    }

    public function test_the_agenda_data_has_every_status_and_completed_visits_use_stock()
    {
        Carbon::setTestNow('2026-11-18 10:00:00');

        (new DemoSeeder)->run();

        $this->assertSame(
            ['cancelled', 'completed', 'confirmed', 'no_show', 'pending'],
            Appointment::pluck('status')->unique()->sort()->values()->all(),
        );
        $this->assertGreaterThan(0, StockMovement::where('type', 'outbound')->count());
    }

    public function test_each_completed_appointment_is_paid_and_a_few_stay_outstanding()
    {
        Carbon::setTestNow('2026-11-18 10:00:00');

        (new DemoSeeder)->run();

        $completed = Appointment::completed()->with('payments')->get();
        $this->assertGreaterThan(0, $completed->count());
        $this->assertSame($completed->count(), Payment::count());

        $outstanding = 0;

        foreach ($completed as $appointment) {
            $this->assertCount(1, $appointment->payments);
            $payment = $appointment->payments->first();
            $this->assertLessThanOrEqual($appointment->price, $payment->amount);
            $this->assertSame($appointment->starts_at->toDateString(), $payment->received_on->toDateString());
            $outstanding += $appointment->outstandingBalance() > 0 ? 1 : 0;
        }

        $this->assertGreaterThanOrEqual(2, $outstanding);
        $this->assertLessThan($completed->count() / 2, $outstanding);
        $this->assertEqualsCanonicalizing(
            ['bank_transfer', 'card', 'cash'],
            Payment::pluck('method')->unique()->values()->all(),
        );
    }

    public function test_it_creates_nine_expenses_paid_before_the_cutoff_and_pending_from_it_on()
    {
        Carbon::setTestNow('2026-11-18 10:00:00');

        (new DemoSeeder)->run();

        $expenses = Expense::all();
        $this->assertCount(9, $expenses);
        $this->assertEqualsCanonicalizing(
            ['fixed', 'other', 'variable'],
            $expenses->map(fn ($e) => $e->kind->value)->unique()->values()->all(),
        );

        $calendar = CalendarRules::runningOn();

        foreach ($expenses as $expense) {
            $this->assertSame('2026-11', $expense->date->format('Y-m'));
            $this->assertContains($expense->vat_rate, [23, 0]);
            $this->assertGreaterThan(0, $expense->amount);

            if ($calendar->isBeforeCutoff($expense->date)) {
                $this->assertSame('paid', $expense->status->value);
                $this->assertSame($expense->date->toDateString(), $expense->paid_at->toDateString());
            } else {
                $this->assertSame('pending', $expense->status->value);
                $this->assertNull($expense->paid_at);
            }
        }

        $this->assertEqualsCanonicalizing(
            ['paid', 'pending'],
            $expenses->map(fn ($e) => $e->status->value)->unique()->values()->all(),
        );
    }

    public function test_it_creates_nine_obligations_done_before_the_cutoff_and_to_do_from_it_on()
    {
        Carbon::setTestNow('2026-11-18 10:00:00');

        (new DemoSeeder)->run();

        $obligations = Obligation::all();
        $this->assertCount(9, $obligations);
        $this->assertEqualsCanonicalizing(
            ['irs', 'iva', 'other', 'social_security'],
            $obligations->map(fn ($o) => $o->type->value)->unique()->values()->all(),
        );

        $calendar = CalendarRules::runningOn();

        foreach ($obligations as $obligation) {
            $this->assertSame('2026-11', $obligation->due_date->format('Y-m'));
            $this->assertSame(
                $calendar->isBeforeCutoff($obligation->due_date) ? 'done' : 'todo',
                $obligation->status->value,
            );
        }

        $this->assertEqualsCanonicalizing(
            ['done', 'todo'],
            $obligations->map(fn ($o) => $o->status->value)->unique()->values()->all(),
        );
        $unconfirmed = $obligations->whereNull('amount');
        $this->assertCount(3, $unconfirmed);
        $this->assertSame('todo', $unconfirmed->map(fn ($o) => $o->status->value)->unique()->sole());
    }

    public function test_the_default_seeder_creates_only_the_login()
    {
        (new DatabaseSeeder)->run();

        $this->assertSame(1, User::count());
        $this->assertSame(0, Client::count());
    }
}
