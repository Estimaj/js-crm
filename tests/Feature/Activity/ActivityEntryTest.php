<?php

namespace Tests\Feature\Activity;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ActivityEntry;
use App\Models\Client;
use App\Models\ClientFile;
use App\Models\ServiceCategory;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use JsonSerializable;
use RuntimeException;
use Tests\TestCase;

class ActivityEntryTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) Safari/605.1.15';

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::factory()->create(['password' => 'password']);
    }

    public function test_a_page_load_records_who_what_and_the_component_with_its_props(): void
    {
        Supplier::factory()->create(['name' => 'Casa das Tintas']);

        $this->actingAs($this->staff)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->withHeader('User-Agent', self::BROWSER)
            ->get('/suppliers?from=menu')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('suppliers/index')->has('name')->has('quote'));

        $entry = ActivityEntry::query()->sole();

        $this->assertSame($this->staff->id, $entry->user_id);
        $this->assertSame('GET', $entry->method);
        $this->assertSame('suppliers.index', $entry->route_name);
        $this->assertSame('/suppliers?from=menu', $entry->address);
        $this->assertSame(200, $entry->status);
        $this->assertGreaterThanOrEqual(0, $entry->duration_ms);
        $this->assertSame('203.0.113.7', $entry->ip_address);
        $this->assertSame(self::BROWSER, $entry->user_agent);
        $this->assertNull($entry->trace_id);
        $this->assertNotNull($entry->created_at);
        $this->assertFalse($entry->trimmed);
        $this->assertFalse($entry->truncated);
        $this->assertSame(['from' => 'menu'], $this->sent($entry));

        $output = $this->answer($entry);

        $this->assertSame('suppliers/index', $output['component']);
        $this->assertSame('Casa das Tintas', $output['props']['suppliers'][0]['name']);
        $this->assertSame($this->staff->id, $output['props']['auth']['user']['id']);
        $this->assertArrayNotHasKey('name', $output['props']);
        $this->assertArrayNotHasKey('quote', $output['props']);
    }

    public function test_an_xhr_page_visit_records_the_component_and_its_props(): void
    {
        Supplier::factory()->create(['name' => 'Casa das Tintas']);

        $this->actingAs($this->staff)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->inertiaVersion()])
            ->get('/suppliers')
            ->assertOk()
            ->assertHeader('X-Inertia', 'true');

        $output = $this->answer(ActivityEntry::query()->sole());

        $this->assertSame('suppliers/index', $output['component']);
        $this->assertSame('Casa das Tintas', $output['props']['suppliers'][0]['name']);
        $this->assertArrayNotHasKey('name', $output['props']);
        $this->assertArrayNotHasKey('quote', $output['props']);
    }

    public function test_a_json_response_records_its_body(): void
    {
        Client::factory()->create(['name' => 'Ana Silva', 'phone' => null]);

        $this->actingAs($this->staff)
            ->postJson('/clients/duplicate-check', ['name' => 'Ana Silva'])
            ->assertOk()
            ->assertExactJson(['name' => true, 'phone' => false]);

        $entry = ActivityEntry::query()->sole();

        $this->assertSame('clients.duplicate-check', $entry->route_name);
        $this->assertSame(['name' => 'Ana Silva'], $this->sent($entry));
        $this->assertSame(['name' => true, 'phone' => false], $this->answer($entry));
    }

    public function test_a_redirect_records_its_target_and_flash_message(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Unhas']);

        $this->actingAs($this->staff)
            ->delete('/service-categories/'.$category->id)
            ->assertRedirect('/service-categories');

        $entry = ActivityEntry::query()->sole();
        $output = $this->answer($entry);

        $this->assertSame('DELETE', $entry->method);
        $this->assertSame(302, $entry->status);
        $this->assertSame(url('/service-categories'), $output['redirect']);
        $this->assertSame(session('notice'), $output['flash']['notice']);
        $this->assertArrayNotHasKey('errors', $output);
    }

    public function test_a_refused_save_records_the_validation_errors_and_what_was_typed(): void
    {
        $this->actingAs($this->staff)
            ->from('/suppliers/create')
            ->post('/suppliers', ['name' => '', 'email' => 'not-an-address'])
            ->assertRedirect('/suppliers/create')
            ->assertSessionHasErrors(['name', 'email']);

        $entry = ActivityEntry::query()->sole();
        $output = $this->answer($entry);

        $this->assertSame('not-an-address', $this->sent($entry)['email']);
        $this->assertSame(url('/suppliers/create'), $output['redirect']);
        $this->assertSame(session('errors')->first('email'), $output['errors']['email'][0]);
        $this->assertArrayHasKey('name', $output['errors']);
    }

    public function test_an_upload_and_a_download_record_name_type_and_size_only(): void
    {
        Storage::fake('local');
        $client = Client::factory()->create();

        $this->actingAs($this->staff)
            ->post('/clients/'.$client->id.'/files', [
                'file' => UploadedFile::fake()->createWithContent('consentimento-João.pdf', 'SECRET-CONTENT'),
            ])
            ->assertRedirect();

        $upload = ActivityEntry::query()->sole();

        $this->assertSame(
            ['name' => 'consentimento-João.pdf', 'type' => 'application/pdf', 'size' => 14],
            $this->sent($upload)['file'],
        );
        $this->assertStringNotContainsString('SECRET-CONTENT', $upload->input.$upload->output);

        $file = ClientFile::query()->sole();
        ActivityEntry::query()->delete();

        $response = $this->actingAs($this->staff)->get("/clients/{$client->id}/files/{$file->id}")->assertOk();

        $this->assertSame('SECRET-CONTENT', $response->streamedContent());

        $download = ActivityEntry::query()->sole();

        $this->assertSame(
            ['file' => ['name' => 'consentimento-João.pdf', 'type' => $file->mime_type, 'size' => 14]],
            $this->answer($download),
        );
        $this->assertStringNotContainsString('SECRET-CONTENT', (string) $download->output);
    }

    public function test_a_failed_request_records_its_status_and_no_body(): void
    {
        $this->actingAs($this->staff)->get('/clients/999999')->assertNotFound();

        $entry = ActivityEntry::query()->sole();

        $this->assertSame(404, $entry->status);
        $this->assertSame('clients.show', $entry->route_name);
        $this->assertNull($entry->output);
    }

    public function test_a_server_error_records_its_status_and_no_body(): void
    {
        $this->app['router']->middleware('web')->post('/explodes', fn () => throw new RuntimeException('boom'));

        $this->actingAs($this->staff)->post('/explodes', ['price' => '12,50'])->assertStatus(500);

        $entry = ActivityEntry::query()->sole();

        $this->assertSame(500, $entry->status);
        $this->assertSame(['price' => '12,50'], $this->sent($entry));
        $this->assertNull($entry->output);
    }

    /** The routing pipeline renders an exception where it is thrown, so the middleware still gets a response. */
    public function test_a_controller_that_throws_on_a_real_route_is_recorded(): void
    {
        Exceptions::fake();
        Schema::rename('suppliers', 'suppliers_gone');

        $this->actingAs($this->staff)->get('/suppliers')->assertInternalServerError();

        $entry = ActivityEntry::query()->sole();

        $this->assertSame(500, $entry->status);
        $this->assertSame('suppliers.index', $entry->route_name);
        Exceptions::assertReported(QueryException::class);
    }

    public function test_a_middleware_that_throws_on_a_real_route_is_recorded(): void
    {
        Exceptions::fake();
        $router = $this->app['router'];
        $router->aliasMiddleware('explodes', fn () => throw new RuntimeException('boom'));
        $router->getRoutes()->getByName('suppliers.index')->middleware('explodes');

        $this->actingAs($this->staff)->get('/suppliers')->assertInternalServerError();

        $this->assertSame(500, ActivityEntry::query()->sole()->status);
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'boom');
    }

    public function test_a_failed_csrf_check_is_recorded(): void
    {
        // The check is skipped in tests unless the middleware is told it is not in one.
        $this->app->bind(ValidateCsrfToken::class, fn (Application $app) => new class($app, $app->make(Encrypter::class)) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $this->actingAs($this->staff)
            ->post('/suppliers', ['name' => 'Ana', '_token' => 'stale'])
            ->assertStatus(419);

        $entry = ActivityEntry::query()->sole();

        $this->assertSame(419, $entry->status);
        $this->assertSame('suppliers.store', $entry->route_name);
        $this->assertSame(['name' => 'Ana', '_token' => '[Filtered]'], $this->sent($entry));
    }

    /** Inertia answers a visit from an outdated page with a full-page redirect, which is a 409. */
    public function test_an_outdated_page_visit_records_where_it_was_sent(): void
    {
        $this->actingAs($this->staff)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => 'outdated'])
            ->get('/suppliers')
            ->assertStatus(409);

        $this->assertSame(['redirect' => url('/suppliers')], $this->answer(ActivityEntry::query()->sole()));
    }

    public function test_passwords_and_tokens_are_masked_in_the_input_but_error_messages_are_kept(): void
    {
        $this->actingAs($this->staff)
            ->from('/settings/password')
            ->put('/settings/password', [
                'current_password' => 'wrong-secret',
                'password' => 'new-secret',
                'password_confirmation' => 'other-secret',
                'token' => 'token-secret',
                '_token' => 'csrf-secret',
                'nested' => [['password' => 'nested-secret']],
            ])
            ->assertSessionHasErrors('current_password');

        $entry = ActivityEntry::query()->sole();
        $input = $this->sent($entry);

        foreach (['current_password', 'password', 'password_confirmation', 'token', '_token'] as $field) {
            $this->assertSame('[Filtered]', $input[$field], $field);
        }

        $this->assertSame('[Filtered]', $input['nested'][0]['password']);
        $this->assertStringNotContainsString('-secret', $entry->input.$entry->output.$entry->address);
        $this->assertSame(
            session('errors')->first('current_password'),
            $this->answer($entry)['errors']['current_password'][0],
        );
    }

    public function test_tokens_are_masked_in_the_address(): void
    {
        $this->actingAs($this->staff)
            ->get('/reset-password/link-secret?email=ana@example.test&token=query-secret&a%5Bpassword%5D=deep-secret')
            ->assertRedirect();

        $entry = ActivityEntry::query()->sole();

        $this->assertSame(
            '/reset-password/[Filtered]?email=ana@example.test&token=[Filtered]&a%5Bpassword%5D=[Filtered]',
            $entry->address,
        );
        $this->assertStringNotContainsString('-secret', $entry->input.$entry->output);
    }

    public function test_a_reset_token_is_masked_in_a_redirect_target(): void
    {
        $this->actingAs($this->staff)
            ->from('/reset-password/link-secret')
            ->post('/suppliers', ['name' => '', 'token' => 'link-secret'])
            ->assertRedirect('/reset-password/link-secret');

        $entry = ActivityEntry::query()->sole();

        $this->assertSame(url('/reset-password/[Filtered]'), $this->answer($entry)['redirect']);
        $this->assertStringNotContainsString('-secret', $entry->input.$entry->output.$entry->address);
    }

    public function test_long_lists_are_trimmed_to_50_with_the_total_noted(): void
    {
        $this->actingAs($this->staff)
            ->postJson('/clients/duplicate-check', [
                'name' => 'Ana',
                'lines' => range(1, 340),
                'groups' => [['items' => range(1, 60)]],
                'exact' => range(1, 50),
            ])
            ->assertOk();

        $entry = ActivityEntry::query()->sole();
        $input = $this->sent($entry);

        $this->assertSame([...range(1, 50), '[trimmed: showing 50 of 340]'], $input['lines']);
        $this->assertSame([...range(1, 50), '[trimmed: showing 50 of 60]'], $input['groups'][0]['items']);
        $this->assertSame(range(1, 50), $input['exact']);
        $this->assertTrue($entry->trimmed);
        $this->assertFalse($entry->truncated);
    }

    public function test_long_lists_in_the_output_are_trimmed_too(): void
    {
        Supplier::factory()->count(60)->create();

        $this->actingAs($this->staff)
            ->get('/suppliers')
            ->assertInertia(fn (Assert $page) => $page->has('suppliers', 60));

        $entry = ActivityEntry::query()->sole();

        $this->assertCount(51, $this->answer($entry)['props']['suppliers']);
        $this->assertSame('[trimmed: showing 50 of 60]', $this->answer($entry)['props']['suppliers'][50]);
        $this->assertTrue($entry->trimmed);
    }

    public function test_a_body_over_64_kb_is_cut_without_splitting_a_character(): void
    {
        // `{"name":"A` is 10 bytes and each ç is 2, so the cut at 65536 falls in the middle of one only if unguarded.
        $this->actingAs($this->staff)
            ->postJson('/clients/duplicate-check', ['name' => 'Ana', 'notes' => str_repeat('ç', 40_000)])
            ->assertOk();

        $entry = ActivityEntry::query()->sole();

        $this->assertLessThanOrEqual(65_536, strlen($entry->input));
        $this->assertGreaterThan(65_530, strlen($entry->input));
        $this->assertTrue(mb_check_encoding($entry->input, 'UTF-8'));
        $this->assertStringEndsWith('ç', $entry->input);
        $this->assertTrue($entry->truncated);
        $this->assertFalse($entry->trimmed);
    }

    public function test_nothing_from_someone_not_signed_in_is_recorded(): void
    {
        $email = $this->staff->email;

        $this->get('/login')->assertOk();
        $this->from('/login')
            ->post('/login', ['email' => $email, 'password' => 'wrong-secret'])
            ->assertSessionHasErrors('email');
        $this->post('/forgot-password', ['email' => $email])->assertRedirect();
        $this->post('/reset-password', ['token' => 'a-token', 'email' => $email, 'password' => 'a-secret'])->assertRedirect();
        $this->get('/suppliers')->assertRedirect('/login');
        $this->post('/suppliers', ['name' => 'Ana'])->assertRedirect('/login');

        $this->assertSame(0, ActivityEntry::query()->count());
    }

    public function test_signing_in_and_out_is_recorded_against_the_staff_member(): void
    {
        $this->post('/login', ['email' => $this->staff->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->post('/logout')->assertRedirect('/');

        $this->assertSame(
            [['/login', $this->staff->id], ['/logout', $this->staff->id]],
            ActivityEntry::query()->orderBy('id')->get()
                ->map(fn (ActivityEntry $entry) => [$entry->address, $entry->user_id])->all(),
        );
        $this->assertSame('[Filtered]', $this->sent(ActivityEntry::query()->orderBy('id')->first())['password']);
    }

    /** The rate limiter answers before the controller runs. */
    public function test_a_request_stopped_by_a_middleware_is_recorded(): void
    {
        $this->actingAs($this->staff);

        foreach (range(1, 6) as $attempt) {
            $this->post('/email/verification-notification')->assertRedirect();
        }

        $this->post('/email/verification-notification')->assertTooManyRequests();

        $this->assertSame(7, ActivityEntry::query()->count());
        $this->assertSame(429, ActivityEntry::query()->orderByDesc('id')->first()->status);
    }

    public function test_unknown_addresses_and_the_health_check_are_not_recorded(): void
    {
        $this->actingAs($this->staff)->get('/nothing-here')->assertNotFound();
        $this->post('/nothing-here')->assertNotFound();
        $this->get('/up')->assertOk();

        $this->assertSame(0, ActivityEntry::query()->count());
    }

    public function test_no_other_header_and_no_cookie_is_stored(): void
    {
        $this->actingAs($this->staff)
            ->withUnencryptedCookie('remember_me', 'cookie-value-to-drop')
            ->withHeaders([
                'Authorization' => 'Bearer header-value-to-drop',
                'Referer' => 'http://localhost/header-value-to-drop',
                'X-Custom' => 'header-value-to-drop',
            ])
            ->get('/suppliers')
            ->assertOk();

        $this->assertStringNotContainsString('to-drop', json_encode(ActivityEntry::query()->sole()->getAttributes()));
    }

    public function test_recording_is_on_by_default_and_stops_when_turned_off(): void
    {
        $this->assertTrue(config('activity.enabled'));

        config(['activity.enabled' => false]);

        $this->actingAs($this->staff)->get('/suppliers')->assertOk();
        $this->post('/logout')->assertRedirect('/');

        $this->assertSame(0, ActivityEntry::query()->count());
    }

    public function test_a_failing_write_leaves_the_response_unchanged_and_is_reported_without_the_bodies(): void
    {
        Exceptions::fake();
        Schema::rename('activity_entries', 'activity_entries_gone');

        $this->actingAs($this->staff)
            ->postJson('/clients/duplicate-check', ['name' => 'Benedita'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(function (RuntimeException $e): bool {
            $text = $e->getMessage().$e->getPrevious()?->getMessage();

            return str_contains($text, 'activity_entries') && ! str_contains($text, 'Benedita');
        });
    }

    public function test_a_failure_while_building_an_entry_leaves_the_response_unchanged_and_is_reported(): void
    {
        Exceptions::fake();

        $breaks = new class implements JsonSerializable
        {
            private int $reads = 0;

            public function jsonSerialize(): string
            {
                // The page itself reads the prop first. The entry reads it second.
                return ++$this->reads === 1 ? 'shown' : throw new RuntimeException('cannot be read again');
            }
        };

        $this->app['router']->middleware('web')->get('/breaks', fn () => Inertia::render('dashboard', ['value' => $breaks]));

        $this->actingAs($this->staff)->get('/breaks')->assertOk()->assertSee('shown');

        $this->assertSame(0, ActivityEntry::query()->count());
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'cannot be read again');
    }

    private function inertiaVersion(): string
    {
        return (string) app(HandleInertiaRequests::class)->version(request());
    }

    private function sent(ActivityEntry $entry): mixed
    {
        return json_decode((string) $entry->input, true, flags: JSON_THROW_ON_ERROR);
    }

    private function answer(ActivityEntry $entry): mixed
    {
        return json_decode((string) $entry->output, true, flags: JSON_THROW_ON_ERROR);
    }
}
