<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\ClientSort;
use App\Http\Requests\ClientRequest;
use App\Http\Requests\DuplicateClientRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientFile;
use App\Services\Appointments\AppointmentRowService;
use App\Services\Clients\ClientFiguresService;
use App\Services\Clients\DuplicateClientService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientsController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(
        private readonly AppointmentRowService $rows,
        private readonly ClientFiguresService $figures,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $sort = ClientSort::tryFrom($request->string('sort')->toString()) ?? ClientSort::Name;

        return Inertia::render('clients/index', [
            'clients' => $this->figures->list($search, $sort, self::PER_PAGE),
            'search' => $search,
            'sort' => $sort,
            'summary' => $this->figures->summary(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('clients/form', ['client' => null]);
    }

    /**
     * Whether an active Client already has the name or the phone typed into a Client form. Only the two flags come back.
     */
    public function duplicateCheck(DuplicateClientRequest $request, DuplicateClientService $duplicates): JsonResponse
    {
        $validated = $request->validated();

        return response()->json($duplicates->check(
            $validated['name'] ?? null,
            $validated['phone'] ?? null,
            isset($validated['exclude_client_id']) ? (int) $validated['exclude_client_id'] : null,
        ));
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        Client::query()->create($request->clientAttributes());

        return to_route('clients.index');
    }

    /**
     * The Client history: details, Visits, what is coming up, value by Service, what is owed and files.
     */
    public function show(Client $client): Response
    {
        $appointments = $client->appointments()
            ->with(['service', 'user', 'payments'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get();

        $visits = $appointments->where('status', AppointmentStatus::Completed->value)->values();

        return Inertia::render('clients/history', [
            'client' => [
                ...$client->only(['id', 'name', 'phone', 'email', 'nif', 'notes', 'colour_formula']),
                'birth_date' => $client->birth_date === null ? null : Format::date($client->birth_date),
                'archived' => $client->trashed(),
            ],
            'visits' => $visits->map(fn (Appointment $visit) => [
                ...$this->rows->historyRow($visit),
                'staff' => $visit->user->name,
                'colour_formula' => $visit->colour_formula,
                'notes' => $visit->notes,
                ...$this->figures->visitBalance($visit),
            ])->all(),
            'upcoming' => $appointments
                ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
                ->where('starts_at', '>=', CarbonImmutable::now())
                ->sortBy([['starts_at', 'asc'], ['id', 'asc']])
                ->map(fn (Appointment $appointment) => $this->rows->historyRow($appointment))
                ->values()->all(),
            ...$this->figures->historyFigures($visits),
            'files' => $this->files($client),
        ]);
    }

    public function edit(Client $client): Response
    {
        return Inertia::render('clients/form', [
            'client' => [
                ...$client->only(['id', 'name', 'phone', 'email', 'nif', 'notes']),
                'birth_date' => $client->birth_date?->toDateString(),
            ],
        ]);
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->clientAttributes());

        return to_route('clients.index');
    }

    /**
     * Archives the Client: it leaves the list, their history stays.
     */
    public function destroy(Client $client): RedirectResponse
    {
        $client->delete();

        return to_route('clients.index');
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
