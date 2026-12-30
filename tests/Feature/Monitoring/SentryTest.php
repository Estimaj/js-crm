<?php

namespace Tests\Feature\Monitoring;

use App\Models\ActivityEntry;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sentry\Event;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\TestCase;

/** The SDK is on here, with a transport that keeps what it would have sent. */
class SentryTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'zulmira.staff@example.test';

    /** Joined at run time: a stack frame carries its source line, so the whole words must not be written here. */
    private const CLIENT = 'Bene'.'dita';

    /** @var TransportInterface&object{events: list<Event>} */
    private TransportInterface $transport;

    public function createApplication(): Application
    {
        $this->transport = new class implements TransportInterface
        {
            /** @var list<Event> */
            public array $events = [];

            public function send(Event $event): Result
            {
                $this->events[] = $event;

                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };

        $app = require Application::inferBasePath().'/bootstrap/app.php';

        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app->make('config')->set([
                'sentry.dsn' => 'https://public@sentry.invalid/1',
                'sentry.transport' => $this->transport,
                'sentry.enable_logs' => true,
                // The source lines around a stack frame would put this file's own words in the event.
                'sentry.data_collection.frame_context_lines' => 0,
                'logging.default' => 'stack',
                'logging.channels.stack.channels' => ['sentry_logs'],
            ]);
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_every_request_is_traced_and_carries_only_the_staff_id(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->get('/dashboard')->assertOk();

        $sent = $this->sent();

        $this->assertSame(1.0, config('sentry.traces_sample_rate'));
        $this->assertStringContainsString('"transaction":"\/dashboard"', $sent);
        $this->assertStringContainsString('"user":{"id":'.$staff->id.',"username":null,"email":null,"ip_address":null', $sent);
        $this->assertStringNotContainsString(self::EMAIL, $sent);
        $this->assertStringNotContainsString('Zulmira', $sent);
        $this->assertStringNotContainsString('127.0.0.1', $sent);
    }

    public function test_signing_out_removes_the_staff_id(): void
    {
        $this->actingAs($this->staff())->get('/dashboard')->assertOk();
        $this->post('/logout')->assertRedirect('/');
        $this->transport->events = [];

        \Sentry\captureMessage('after signing out');

        $this->assertStringContainsString('after signing out', $this->sent());
        $this->assertStringNotContainsString('"user":', $this->sent());
    }

    public function test_signing_in_sends_no_email_or_ip(): void
    {
        $this->staff();

        $this->post('/login', ['email' => self::EMAIL, 'password' => 'password'])->assertRedirect('/dashboard');

        $sent = $this->sent();

        $this->assertStringContainsString('"transaction":"\/login"', $sent);
        $this->assertStringNotContainsString('http.request.body.data', $sent);
        $this->assertStringNotContainsString('zulmira', $sent);
        $this->assertStringNotContainsString('127.0.0.1', $sent);
    }

    public function test_search_text_stays_out_of_traces(): void
    {
        $this->actingAs($this->staff())
            ->withHeader('Referer', 'http://localhost/clients?search='.self::CLIENT)
            ->get('/clients?search='.self::CLIENT.'&page=1')
            ->assertOk();

        $this->assertStringContainsString('search=[Filtered]&page=1', $this->sent());
        $this->assertStringNotContainsStringIgnoringCase(self::CLIENT, $this->sent());
    }

    /** A failing query is the worst case: Laravel writes the bound search text into the exception message. */
    public function test_search_text_stays_out_of_errors_logs_and_breadcrumbs(): void
    {
        $staff = $this->staff();
        DB::statement('ALTER TABLE clients RENAME TO clients_gone');

        $this->actingAs($staff)->get('/clients?search='.self::CLIENT)->assertStatus(500);
        \Sentry\logger()->flush();

        $sent = $this->sent();

        $this->assertStringContainsString('SQL: [Filtered])', $sent);
        $this->assertStringContainsString('"type":"log"', $sent);
        $this->assertStringNotContainsStringIgnoringCase(self::CLIENT, $sent);
        $this->assertStringNotContainsString(self::EMAIL, $sent);
    }

    public function test_a_request_body_is_sent_with_an_error_with_its_secrets_masked(): void
    {
        $staff = $this->staff();
        DB::statement('ALTER TABLE clients RENAME TO clients_gone');

        $this->actingAs($staff)
            ->postJson('/clients/duplicate-check', [
                'name' => self::CLIENT,
                'password' => 'first'.'-secret',
                'password_confirmation' => 'second'.'-secret',
                'current_password' => 'third'.'-secret',
                'token' => 'fourth'.'-secret',
                'nested' => ['password' => 'fifth'.'-secret'],
            ])
            ->assertStatus(500);
        \Sentry\logger()->flush();

        $sent = $this->sent();

        $this->assertStringContainsString('"name":"'.self::CLIENT.'"', $sent);
        $this->assertStringContainsString('"password":"[Filtered]"', $sent);
        $this->assertStringNotContainsString('-secret', $sent);
    }

    public function test_the_activity_entry_carries_the_trace_id(): void
    {
        $trace = str_repeat('ab12', 8);

        // The browser SDK sends this header, so one click's requests share a trace id.
        $this->actingAs($this->staff())
            ->withHeader('sentry-trace', $trace.'-'.str_repeat('cd34', 4).'-1')
            ->get('/dashboard')
            ->assertOk();

        $this->assertSame($trace, ActivityEntry::query()->sole()->trace_id);
    }

    public function test_a_failed_activity_write_is_sent_to_sentry(): void
    {
        $staff = $this->staff();
        Schema::rename('activity_entries', 'activity_entries_gone');

        $this->actingAs($staff)->postJson('/clients/duplicate-check', ['name' => self::CLIENT])->assertOk();
        \Sentry\logger()->flush();

        $this->assertStringContainsString('Activity entry not written', $this->sent());
    }

    private function staff(): User
    {
        return User::factory()->create([
            'name' => 'Zulmira Staff',
            'email' => self::EMAIL,
            'password' => 'password',
        ]);
    }

    /** Everything the SDK handed to its transport, in the form it goes over the wire. */
    private function sent(): string
    {
        $serializer = new PayloadSerializer(SentrySdk::getCurrentHub()->getClient()->getOptions());

        return implode("\n", array_map($serializer->serialize(...), $this->transport->events));
    }
}
