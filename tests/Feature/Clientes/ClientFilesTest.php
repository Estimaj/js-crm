<?php

namespace Tests\Feature\Clientes;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->client = Client::factory()->create();
    }

    private function upload(?UploadedFile $file = null, ?User $by = null, ?Client $client = null)
    {
        return $this->actingAs($by ?? $this->user)->post(
            '/clientes/'.($client ?? $this->client)->id.'/ficheiros',
            ['file' => $file ?? UploadedFile::fake()->create('consent.pdf', 120, 'application/pdf')],
        );
    }

    public function test_upload_records_name_type_size_and_uploader(): void
    {
        $this->upload()->assertRedirect();

        $file = ClientFile::query()->sole();
        $this->assertSame($this->client->id, $file->client_id);
        $this->assertSame('consent.pdf', $file->original_name);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertSame(120 * 1024, $file->size_bytes);
        $this->assertSame($this->user->id, $file->uploaded_by);
        Storage::disk('local')->assertExists($file->storage_path);
    }

    public function test_stored_path_does_not_use_the_original_name(): void
    {
        $this->upload(UploadedFile::fake()->create('evil.pdf', 1, 'application/pdf'));

        $path = ClientFile::query()->sole()->storage_path;
        $this->assertStringNotContainsString('evil', $path);
    }

    public function test_upload_requires_a_file_within_the_size_limit(): void
    {
        $this->upload(UploadedFile::fake()->create('big.pdf', 10 * 1024 + 1, 'application/pdf'))->assertSessionHasErrors('file');
        $this->actingAs($this->user)->post('/clientes/'.$this->client->id.'/ficheiros', [])->assertSessionHasErrors('file');

        $this->assertSame(0, ClientFile::query()->count());
    }

    public function test_upload_rejects_executable_types(): void
    {
        $this->upload(UploadedFile::fake()->create('shell.php', 1, 'application/x-php'))->assertSessionHasErrors('file');
    }

    public function test_ficha_receives_the_clients_files_and_the_edit_page_does_not(): void
    {
        $file = ClientFile::factory()->create(['client_id' => $this->client->id, 'uploaded_by' => $this->user->id]);
        ClientFile::factory()->create();

        $this->actingAs($this->user)->get('/clientes/'.$this->client->id.'/edit')
            ->assertInertia(fn (Assert $page) => $page->missing('files'));

        $this->actingAs($this->user)->get('/clientes/'.$this->client->id)
            ->assertInertia(fn (Assert $page) => $page
                ->has('files', 1)
                ->where('files.0.id', $file->id)
                ->where('files.0.name', $file->original_name)
                ->where('files.0.uploaded_by', $this->user->name));
    }

    public function test_download_serves_the_file(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('consent.txt', 'hello'));
        $file = ClientFile::query()->sole();

        $response = $this->actingAs($this->user)->get('/clientes/'.$this->client->id.'/ficheiros/'.$file->id);

        $response->assertOk();
        $this->assertSame('hello', $response->streamedContent());
        $this->assertStringContainsString('consent.txt', $response->headers->get('content-disposition'));
        $this->assertSame('nosniff', $response->headers->get('x-content-type-options'));
    }

    public function test_every_route_is_for_logged_in_staff_only(): void
    {
        $file = ClientFile::factory()->create(['client_id' => $this->client->id]);

        $this->get('/clientes/'.$this->client->id.'/ficheiros/'.$file->id)->assertRedirect('/login');
        $this->post('/clientes/'.$this->client->id.'/ficheiros', ['file' => UploadedFile::fake()->create('a.pdf', 1)])->assertRedirect('/login');
        $this->delete('/clientes/'.$this->client->id.'/ficheiros/'.$file->id)->assertRedirect('/login');
        $this->assertNull($file->fresh()->deleted_at);
        $this->assertSame(1, ClientFile::query()->count());
    }

    public function test_files_are_not_publicly_reachable(): void
    {
        $this->upload();
        $file = ClientFile::query()->sole();

        Storage::disk('local')->assertExists($file->storage_path);
        $this->assertFalse(Storage::disk('public')->exists($file->storage_path));
        $this->assertFalse(file_exists(public_path($file->storage_path)));
    }

    public function test_a_file_is_not_reachable_through_another_client(): void
    {
        $file = ClientFile::factory()->create(['client_id' => $this->client->id]);
        $other = Client::factory()->create();

        $this->actingAs($this->user)->get('/clientes/'.$other->id.'/ficheiros/'.$file->id)->assertNotFound();
        $this->actingAs($this->user)->delete('/clientes/'.$other->id.'/ficheiros/'.$file->id)->assertNotFound();
        $this->assertNull($file->fresh()->deleted_at);
    }

    public function test_any_staff_member_can_download_and_remove(): void
    {
        $this->upload();
        $file = ClientFile::query()->sole();
        $other = User::factory()->create();

        $this->actingAs($other)->get('/clientes/'.$this->client->id.'/ficheiros/'.$file->id)->assertOk();
        $this->actingAs($other)->delete('/clientes/'.$this->client->id.'/ficheiros/'.$file->id)->assertRedirect();
        $this->assertSoftDeleted($file);
    }

    public function test_remove_deletes_the_stored_file_and_hides_it(): void
    {
        $this->upload();
        $file = ClientFile::query()->sole();

        $this->actingAs($this->user)->delete('/clientes/'.$this->client->id.'/ficheiros/'.$file->id)->assertRedirect();

        $this->assertSoftDeleted($file);
        Storage::disk('local')->assertMissing($file->storage_path);
        $this->actingAs($this->user)->get('/clientes/'.$this->client->id.'/ficheiros/'.$file->id)->assertNotFound();
        $this->actingAs($this->user)->get('/clientes/'.$this->client->id)
            ->assertInertia(fn (Assert $page) => $page->has('files', 0));
    }
}
