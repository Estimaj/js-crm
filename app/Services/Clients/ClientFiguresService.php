<?php

namespace App\Services\Clients;

use App\Enums\AppointmentStatus;
use App\Enums\ClientSort;
use App\Models\Appointment;
use App\Models\Client;
use App\Support\Format;
use App\Support\Like;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the Clients pages calculate: Visit counts and totals, the Returning client
 * share and the search. A Visit is a Completed Appointment.
 */
final class ClientFiguresService
{
    /** The window that decides who counts as a Returning client. */
    private const RETURNING_DAYS = 90;

    /**
     * One page of the list, searched by name or phone, with each Client's Visits.
     *
     * @return LengthAwarePaginator<int, array{id: int, name: string, phone: string|null, email: string|null, visits: int, last_visit: string|null}>
     */
    public function list(string $search, ClientSort $sort, int $perPage): LengthAwarePaginator
    {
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

        return Client::query()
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
            ->paginate($perPage)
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
    }

    /**
     * The three cards above the list. The Returning client share is of the Clients
     * with a Visit in the last 90 days, and is null when there are none.
     *
     * @return array{clients: int, returning_share: int|null, new_this_month: int}
     */
    public function summary(): array
    {
        $now = CarbonImmutable::now();

        $recent = Client::query()
            ->whereHas('appointments', fn ($query) => $query
                ->completed()
                ->whereBetween('starts_at', [$now->subDays(self::RETURNING_DAYS), $now]))
            ->withCount(['appointments as visit_count' => fn ($query) => $query->completed()])
            ->get();

        return [
            'clients' => Client::query()->count(),
            'returning_share' => $recent->isEmpty()
                ? null
                : Rounding::halfUp($recent->where('visit_count', '>', 1)->count() / $recent->count() * 100),
            'new_this_month' => Client::query()->where('created_at', '>=', $now->startOfMonth())->count(),
        ];
    }

    /**
     * The totals on a Client's history. Needs `service` and `payments` loaded.
     *
     * @param  Collection<int, Appointment>  $visits
     * @return array<string, mixed>
     */
    public function historyFigures(Collection $visits): array
    {
        return [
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
            'outstanding_label' => Format::money($visits->sum(fn (Appointment $visit) => $this->owed($visit))),
        ];
    }

    /**
     * What one Visit shows about its balance, from the single owed rule.
     *
     * @return array{outstanding_label: string, owes: bool}
     */
    public function visitBalance(Appointment $visit): array
    {
        $owed = $this->owed($visit);

        return ['outstanding_label' => Format::money($owed), 'owes' => $owed > 0];
    }

    /** What a Visit still owes; an overpaid Visit owes nothing. */
    public function owed(Appointment $visit): int
    {
        return max(0, $visit->outstandingBalance());
    }
}
