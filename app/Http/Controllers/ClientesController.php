<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\ClientSort;
use App\Http\Requests\ClientRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientFile;
use App\Support\Format;
use App\Support\Like;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ClientesController extends Controller
{
    private const PER_PAGE = 15;

    /** The window that decides who counts as a Returning client. */
    private const RETURNING_DAYS = 90;

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $sort = ClientSort::tryFrom($request->string('sort')->toString()) ?? ClientSort::Name;

        // A Visit is a Completed Appointment.
        $lastVisit = DB::table('appointments')
            ->selectRaw('MAX(starts_at)')
            ->whereColumn('appointments.client_id', 'clients.id')
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNull('deleted_at');

        $visitCount = DB::table('appointments')
            ->selectRaw('COUNT(*)')
            ->whereColumn('appointments.client_id', 'clients.id')
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNull('deleted_at');

        $clients = Client::query()
            ->select(['id', 'name', 'phone', 'email'])
            ->selectSub($lastVisit, 'last_visit')
            ->selectSub($visitCount, 'visit_count')
            ->when($search !== '', function ($query) use ($search) {
                $like = Like::contains($search);

                $query->where(fn ($query) => $query
                    ->whereRaw("name LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$like]));
            })
            // Most recent Visit first; Clients without one last.
            ->when($sort === ClientSort::Visit, fn ($query) => $query->orderByRaw('last_visit IS NULL')->orderByDesc('last_visit'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Client $client) => [
                'id' => $client->id,
                'name' => $client->name,
                'phone' => $client->phone,
                'email' => $client->email,
                'visits' => (int) $client->visit_count,
                'last_visit' => $client->last_visit === null
                    ? null
                    // starts_at is stored in app.timezone, so read it back in that zone.
                    : Format::date(new DateTimeImmutable($client->last_visit, new DateTimeZone(config('app.timezone')))),
            ]);

        return Inertia::render('clientes/index', [
            'clients' => $clients,
            'search' => $search,
            'sort' => $sort,
            'summary' => $this->summary(),
        ]);
    }

    /**
     * The three cards above the list. The Returning client share is of the Clients
     * with a Visit in the last 90 days, and is null when there are none.
     *
     * @return array{clients: int, returning_share: int|null, new_this_month: int}
     */
    private function summary(): array
    {
        $now = CarbonImmutable::now();

        $recent = Client::query()
            ->whereHas('appointments', fn ($query) => $query
                ->where('status', AppointmentStatus::Completed->value)
                ->whereBetween('starts_at', [$now->subDays(self::RETURNING_DAYS), $now]))
            ->withCount(['appointments as visit_count' => fn ($query) => $query->where('status', AppointmentStatus::Completed->value)])
            ->get();

        return [
            'clients' => Client::query()->count(),
            'returning_share' => $recent->isEmpty()
                ? null
                : Rounding::halfUp($recent->where('visit_count', '>', 1)->count() / $recent->count() * 100),
            'new_this_month' => Client::query()->where('created_at', '>=', $now->startOfMonth())->count(),
        ];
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
                ...$this->appointmentRow($visit),
                'staff' => $visit->user->name,
                'colour_formula' => $visit->colour_formula,
                'notes' => $visit->notes,
                'outstanding_label' => Format::money(max(0, $visit->outstandingBalance())),
                'owes' => $visit->outstandingBalance() > 0,
            ])->all(),
            'upcoming' => $appointments
                ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
                ->where('starts_at', '>=', CarbonImmutable::now())
                ->sortBy([['starts_at', 'asc'], ['id', 'asc']])
                ->map(fn (Appointment $appointment) => $this->appointmentRow($appointment))
                ->values()->all(),
            'value_by_service' => $visits->groupBy('service_id')
                ->map(fn ($group) => [
                    'service' => $group->first()->service->name,
                    'visits' => $group->count(),
                    'total' => $group->sum('price'),
                ])
                ->sortBy([['total', 'desc'], ['service', 'asc']])
                ->map(fn (array $row) => [
                    'service' => $row['service'],
                    'visits' => $row['visits'],
                    'total_label' => Format::money($row['total']),
                ])
                ->values()->all(),
            'visit_count' => $visits->count(),
            'total_label' => Format::money($visits->sum('price')),
            'average_label' => $visits->isEmpty() ? null : Format::money(Rounding::halfUp($visits->sum('price') / $visits->count())),
            // An overpaid Visit never offsets what another one owes.
            'outstanding_label' => Format::money($visits->sum(fn (Appointment $visit) => max(0, $visit->outstandingBalance()))),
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

    /** @return array<string, mixed> */
    private function appointmentRow(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'date' => Format::date($appointment->starts_at),
            'time' => $appointment->starts_at->format('H:i'),
            'service' => $appointment->service->name,
            'status' => $appointment->status,
            'price_label' => Format::money($appointment->price),
        ];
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
