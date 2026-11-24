<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\ClientSort;
use App\Http\Requests\ClientRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientFile;
use App\Services\Agenda\AppointmentRow;
use App\Services\Clients\ClientFigures;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientesController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(
        private readonly AppointmentRow $rows,
        private readonly ClientFigures $figures,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $sort = ClientSort::tryFrom($request->string('sort')->toString()) ?? ClientSort::Name;

        return Inertia::render('clientes/index', [
            'clients' => $this->figures->list($search, $sort, self::PER_PAGE),
            'search' => $search,
            'sort' => $sort,
            'summary' => $this->figures->summary(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('clientes/form', ['client' => null]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        Client::query()->create($request->clientAttributes());

        return to_route('clientes.index');
    }

    /**
     * The Ficha: details, Visits, what is coming up, value by Service, what is owed and files.
     */
    public function show(Client $cliente): Response
    {
        $appointments = $cliente->appointments()
            ->with(['service', 'user', 'payments'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get();

        $visits = $appointments->where('status', AppointmentStatus::Completed->value)->values();

        return Inertia::render('clientes/show', [
            'client' => [
                ...$cliente->only(['id', 'name', 'phone', 'email', 'nif', 'notes', 'colour_formula']),
                'birth_date' => $cliente->birth_date === null ? null : Format::date($cliente->birth_date),
                'archived' => $cliente->trashed(),
            ],
            'visits' => $visits->map(fn (Appointment $visit) => [
                ...$this->rows->ficha($visit),
                'staff' => $visit->user->name,
                'colour_formula' => $visit->colour_formula,
                'notes' => $visit->notes,
                'outstanding_label' => Format::money($this->figures->owed($visit)),
                'owes' => $visit->outstandingBalance() > 0,
            ])->all(),
            'upcoming' => $appointments
                ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
                ->where('starts_at', '>=', CarbonImmutable::now())
                ->sortBy([['starts_at', 'asc'], ['id', 'asc']])
                ->map(fn (Appointment $appointment) => $this->rows->ficha($appointment))
                ->values()->all(),
            ...$this->figures->ficha($visits),
            'files' => $this->files($cliente),
        ]);
    }

    public function edit(Client $cliente): Response
    {
        return Inertia::render('clientes/form', [
            'client' => [
                ...$cliente->only(['id', 'name', 'phone', 'email', 'nif', 'notes']),
                'birth_date' => $cliente->birth_date?->toDateString(),
            ],
        ]);
    }

    public function update(ClientRequest $request, Client $cliente): RedirectResponse
    {
        $cliente->update($request->clientAttributes());

        return to_route('clientes.index');
    }

    /**
     * Archives the Client: it leaves the list, their history stays.
     */
    public function destroy(Client $cliente): RedirectResponse
    {
        $cliente->delete();

        return to_route('clientes.index');
    }

    /** @return list<array<string, mixed>> */
    private function files(Client $client): array
    {
        return $client->files()->with('uploader:id,name')->latest()->latest('id')->get()
            ->map(fn (ClientFile $file) => [
                'id' => $file->id,
                'name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'size_bytes' => $file->size_bytes,
                'uploaded_by' => $file->uploader->name,
                'uploaded_at' => Format::date($file->created_at),
            ])->all();
    }
}
