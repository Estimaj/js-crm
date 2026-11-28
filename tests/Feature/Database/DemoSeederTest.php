<?php

namespace Tests\Feature\Database;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceProduct;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\TestingLoginSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_it_creates_eighteen_products_with_a_cost_and_no_stock()
    {
        (new DemoSeeder)->run();

        $products = Product::withStock()->get();
        $this->assertCount(18, $products);
        $this->assertCount(18, $products->pluck('name')->unique());

        foreach ($products as $product) {
            $this->assertGreaterThan(0, $product->total_cost);
            $this->assertGreaterThan(0, $product->content_quantity);
            $this->assertSame(0, (int) $product->stock);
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

    public function test_the_default_seeder_creates_only_the_login()
    {
        (new DatabaseSeeder)->run();

        $this->assertSame(1, User::count());
        $this->assertSame(0, Client::count());
    }
}
