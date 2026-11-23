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
    public function store(ClientFileRequest $request, Client $cliente): RedirectResponse
    {
        $upload = $request->file('file');

        // Stored under a generated name: the original name is data, never a path.
        $path = $upload->store('client-files', 'local');

        $cliente->files()->create([
            'original_name' => $upload->getClientOriginalName(),
            'storage_path' => $path,
            'mime_type' => $upload->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $upload->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        return back();
    }

    public function show(Client $cliente, ClientFile $ficheiro): StreamedResponse
    {
        $this->ensureBelongs($cliente, $ficheiro);

        if (! Storage::disk('local')->exists($ficheiro->storage_path)) {
            throw new NotFoundHttpException;
        }

        return Storage::disk('local')->download($ficheiro->storage_path, $ficheiro->original_name, [
            'Content-Type' => $ficheiro->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Client $cliente, ClientFile $ficheiro): RedirectResponse
    {
        $this->ensureBelongs($cliente, $ficheiro);

        $ficheiro->delete();
        Storage::disk('local')->delete($ficheiro->storage_path);

        return back();
    }

    private function ensureBelongs(Client $cliente, ClientFile $ficheiro): void
    {
        if ($ficheiro->client_id !== $cliente->id) {
            throw new NotFoundHttpException;
        }
    }
}
