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
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\TimeBlock;
use App\Models\User;
use App\Support\CalendarRules;
use App\Support\Format;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Runs the whole demo at a frozen date and checks it as one: volumes, every
 * module, the cutoff split, repeatability and the totals the Finance page and
 * the dashboard show.
 */
class DemoEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-11-18 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Carbon::setTestNow(self::NOW);
        (new DemoSeeder)->run();
    }

    public function test_the_volumes_match_the_brief_and_every_module_has_rows(): void
    {
        $volumes = [
            Client::class => 30,
            Service::class => 18,
            Product::class => 18,
            Supplier::class => 9,
            Appointment::class => 60,
            TimeBlock::class => 3,
            Expense::class => 9,
            Purchase::class => 9,
            ClientFile::class => 9,
            Obligation::class => 9,
        ];

        foreach ($volumes as $model => $count) {
            $this->assertSame($count, $model::count(), $model);
        }

        foreach ([Payment::class, StockMovement::class, PurchaseLine::class, User::class] as $model) {
            $this->assertGreaterThan(0, $model::count(), $model);
        }
    }

    public function test_appointments_fall_on_business_days_in_the_frozen_month_and_the_cutoff_split_holds(): void
    {
        $calendar = CalendarRules::runningOn();

        foreach (Appointment::all() as $appointment) {
            $this->assertTrue($calendar->isBusinessDay($appointment->starts_at));
            $this->assertSame('2026-11', $appointment->starts_at->format('Y-m'));
            $this->assertSame(
                $calendar->isBeforeCutoff($appointment->starts_at),
                in_array($appointment->status, ['completed', 'cancelled', 'no_show'], true),
            );
        }

        foreach (Expense::all() as $expense) {
            $this->assertSame($calendar->isBeforeCutoff($expense->date), $expense->status->value === 'paid');
        }

        foreach (Obligation::all() as $obligation) {
            $this->assertSame($calendar->isBeforeCutoff($obligation->due_date), $obligation->status->value === 'done');
        }

        $this->assertTrue(Purchase::all()->contains(fn (Purchase $p) => $p->isConfirmed()));
        $this->assertTrue(Purchase::all()->contains(fn (Purchase $p) => ! $p->isConfirmed()));
    }

    public function test_stock_on_hand_equals_the_ledger_and_is_never_negative(): void
    {
        foreach (Product::withStock()->get() as $product) {
            $this->assertSame((int) StockMovement::where('product_id', $product->id)->sum('quantity'), (int) $product->stock);
            $this->assertGreaterThanOrEqual(0, (int) $product->stock);
        }
    }

    public function test_two_runs_in_fresh_databases_give_the_same_names_and_amounts(): void
    {
        $first = $this->snapshot();

        $this->emptyDatabase();
        Storage::fake('local');
        (new DemoSeeder)->run();

        $this->assertSame(30, Client::count());
        $this->assertSame($first, $this->snapshot());
    }

    public function test_finance_totals_match_the_records(): void
    {
        $revenue = (int) Appointment::completed()->sum('price');
        $paidExpenses = (int) Expense::where('status', 'paid')->sum('amount');
        $purchases = (int) PurchaseLine::whereHas('purchase', fn ($q) => $q->confirmed())->sum('total_paid');
        $open = (int) Appointment::whereIn('status', ['pending', 'confirmed'])->sum('price');
        $allExpenses = (int) Expense::sum('amount');

        $this->assertGreaterThan(0, $revenue);
        $this->assertGreaterThan(0, $paidExpenses + $purchases);

        $this->actingAs(User::where('email', 'test@example.com')->firstOrFail())
            ->get('/finance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.revenue', Format::money($revenue))
                ->where('cards.expenses', Format::money($paidExpenses + $purchases))
                ->where('cards.profit', Format::money($revenue - $paidExpenses - $purchases))
                ->where('cards.expected_balance', Format::money($revenue + $open - $allExpenses - $purchases))
                ->where('cards.payments_received', Format::money((int) Payment::sum('amount')))
                ->has('expenses', 9)
            );
    }

    public function test_dashboard_totals_match_the_records(): void
    {
        $revenue = (int) Appointment::completed()->sum('price');
        $toDo = Obligation::where('status', 'todo')->where('due_date', '<=', '2026-12-18')->count();

        $this->assertGreaterThan(0, $revenue);

        $this->actingAs(User::where('email', 'test@example.com')->firstOrFail())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('revenue.month', Format::money($revenue))
                ->where('finance.month_revenue', Format::money($revenue))
                ->has('obligations', $toDo)
            );
    }

    /** Empties every table and resets the id counters, as a fresh database would be. */
    private function emptyDatabase(): void
    {
        DB::statement('PRAGMA defer_foreign_keys = ON');

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table !== 'migrations') {
                DB::table($table)->delete();
            }
        }

        DB::table('sqlite_sequence')->delete();
    }

    /** @return array<string, list<mixed>> */
    private function snapshot(): array
    {
        return [
            'clients' => Client::orderBy('id')->pluck('name')->all(),
            'suppliers' => Supplier::orderBy('id')->pluck('name')->all(),
            'products' => Product::orderBy('id')->pluck('name')->all(),
            'services' => Service::orderBy('id')->get(['name', 'price'])->toArray(),
            'appointments' => Appointment::orderBy('id')->get(['client_id', 'service_id', 'starts_at', 'status', 'price'])->toArray(),
            'payments' => Payment::orderBy('id')->get(['amount', 'method', 'received_on'])->toArray(),
            'expenses' => Expense::orderBy('id')->get(['description', 'amount', 'date', 'status'])->toArray(),
            'obligations' => Obligation::orderBy('id')->get(['description', 'amount', 'due_date', 'status'])->toArray(),
            'purchases' => PurchaseLine::orderBy('id')->get(['units_received', 'total_paid'])->toArray(),
        ];
    }
}
