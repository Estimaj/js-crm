<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientFileRequest;
use App\Models\Client;
use App\Models\ClientFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Files kept with a Client. They sit on the private disk and are only ever
 * served through this controller, behind the auth middleware.
 */
class ClientFilesController extends Controller
{
    public function store(ClientFileRequest $request, Client $client): RedirectResponse
    {
        $upload = $request->file('file');

        // Stored under a generated name: the original name is data, never a path.
        $path = $upload->store('client-files', 'local');

        $client->files()->create([
            'original_name' => $upload->getClientOriginalName(),
            'storage_path' => $path,
            'mime_type' => $upload->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $upload->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        return back();
    }

    public function show(Client $client, ClientFile $file): StreamedResponse
    {
        $this->ensureBelongs($client, $file);

        if (! Storage::disk('local')->exists($file->storage_path)) {
            throw new NotFoundHttpException;
        }

        return Storage::disk('local')->download($file->storage_path, $file->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Client $client, ClientFile $file): RedirectResponse
    {
        $this->ensureBelongs($client, $file);

        $file->delete();
        Storage::disk('local')->delete($file->storage_path);

        return back();
    }

    private function ensureBelongs(Client $client, ClientFile $file): void
    {
        if ($file->client_id !== $client->id) {
            throw new NotFoundHttpException;
        }
    }
}
