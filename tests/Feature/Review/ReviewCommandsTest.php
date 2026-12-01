<?php

namespace Tests\Feature\Review;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_makes_a_record_from_its_factory_and_prints_it(): void
    {
        $this->artisan('review:create', ['model' => 'Client', 'attributes' => ['name=Ana Reis', 'phone=912345678']])
            ->expectsOutputToContain('Created Client #')
            ->expectsOutputToContain('"name":"Ana Reis"')
            ->assertSuccessful();

        $this->assertSame('912345678', Client::where('name', 'Ana Reis')->value('phone'));
    }

    public function test_create_works_with_no_attributes_given(): void
    {
        $this->artisan('review:create', ['model' => 'Client'])->assertSuccessful();

        $this->assertSame(1, Client::count());
    }

    public function test_create_refuses_an_unknown_model_and_writes_nothing(): void
    {
        $this->artisan('review:create', ['model' => 'Unicorn'])
            ->expectsOutputToContain("Unknown model 'Unicorn'")
            ->assertFailed();

        $this->artisan('review:create', ['model' => 'Illuminate\\Foundation\\Auth\\User'])->assertFailed();
    }

    public function test_create_refuses_an_unknown_column_and_writes_nothing(): void
    {
        $this->artisan('review:create', ['model' => 'Client', 'attributes' => ['colour=red']])
            ->expectsOutputToContain("no column 'colour'")
            ->assertFailed();

        $this->assertSame(0, Client::count());
    }

    public function test_create_refuses_attributes_the_database_rejects_and_writes_nothing(): void
    {
        $this->artisan('review:create', ['model' => 'Client', 'attributes' => ['name=null']])
            ->expectsOutputToContain('Nothing was written')
            ->assertFailed();

        $this->assertSame(0, Client::count());
    }

    public function test_create_refuses_a_pair_without_an_equals_sign(): void
    {
        $this->artisan('review:create', ['model' => 'Client', 'attributes' => ['name']])->assertFailed();

        $this->assertSame(0, Client::count());
    }

    public function test_find_looks_records_up_and_changes_nothing(): void
    {
        Client::factory()->create(['name' => 'Ana']);
        Client::factory()->create(['name' => 'Rui']);

        $this->artisan('review:find', ['model' => 'Client', 'conditions' => ['name=Ana']])
            ->expectsOutputToContain('"name":"Ana"')
            ->expectsOutputToContain('1 found')
            ->assertSuccessful();

        $this->artisan('review:find', ['model' => 'Client', 'conditions' => ['name!=Ana']])
            ->expectsOutputToContain('"name":"Rui"')
            ->assertSuccessful();

        $this->assertSame(2, Client::count());
    }

    public function test_find_not_equal_keeps_rows_where_the_column_is_null(): void
    {
        Client::factory()->create(['name' => 'Ana', 'email' => null]);
        Client::factory()->create(['name' => 'Rui', 'email' => 'rui@example.com']);

        $this->artisan('review:find', ['model' => 'Client', 'conditions' => ['email!=rui@example.com']])
            ->expectsOutputToContain('"name":"Ana"')
            ->assertSuccessful();
    }

    public function test_find_does_not_print_hidden_fields(): void
    {
        $this->artisan('review:create', ['model' => 'User', 'attributes' => ['email=x@example.com']])
            ->doesntExpectOutputToContain('"password"')
            ->assertSuccessful();
    }

    public function test_text_that_only_looks_like_a_number_stays_text(): void
    {
        $this->artisan('review:create', ['model' => 'Client', 'attributes' => ['phone=1e3']])->assertSuccessful();

        $this->assertSame('1e3', Client::value('phone'));
    }

    public function test_find_includes_archived_records_and_honours_the_limit(): void
    {
        Client::factory()->count(3)->create();
        Client::first()->delete();

        $this->artisan('review:find', ['model' => 'Client'])->expectsOutputToContain('3 found')->assertSuccessful();
        $this->artisan('review:find', ['model' => 'Client', '--limit' => 2])->expectsOutputToContain('2 found')->assertSuccessful();
    }

    public function test_find_refuses_a_bad_condition_and_an_unknown_model(): void
    {
        $this->artisan('review:find', ['model' => 'Client', 'conditions' => ['name']])->assertFailed();
        $this->artisan('review:find', ['model' => 'Unicorn'])->assertFailed();
        $this->artisan('review:find', ['model' => 'Client', 'conditions' => ['colour=red']])->assertFailed();
    }

    public function test_every_command_refuses_outside_local_and_testing_and_writes_nothing(): void
    {
        Client::factory()->create(['name' => 'Ana']);
        $this->app['env'] = 'production';

        $this->artisan('review:create', ['model' => 'Client'])->expectsOutputToContain('Refused')->assertFailed();
        $this->artisan('review:find', ['model' => 'Client'])->expectsOutputToContain('Refused')->assertFailed();

        $this->app['env'] = 'testing';
        $this->assertSame(['Ana'], Client::pluck('name')->all());
    }
}
