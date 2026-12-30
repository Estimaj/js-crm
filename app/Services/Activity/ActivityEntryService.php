<?php

namespace App\Services\Activity;

use App\Models\ActivityEntry;
use App\Support\ActivityBody;
use Illuminate\Database\QueryException;
use RuntimeException;

/** Writes Activity entries from plain values. */
class ActivityEntryService
{
    /**
     * @param  array{user_id: int|null, method: string, route_name: string|null, address: string, status: int, duration_ms: int, ip_address: string|null, user_agent: string|null, trace_id: string|null}  $request
     * @param  mixed  $input  what was sent, or null when nothing was
     * @param  mixed  $output  what came back, or null when no body is kept
     */
    public function record(array $request, mixed $input, mixed $output): void
    {
        $sent = ActivityBody::encode($input);
        $answer = ActivityBody::encode($output, keepErrorMessages: true);

        try {
            ActivityEntry::query()->create([
                ...$request,
                // Bytes that are not UTF-8 would make MySQL refuse the row.
                'address' => mb_scrub(ActivityBody::address($request['address'])),
                'user_agent' => $request['user_agent'] === null ? null : mb_scrub($request['user_agent']),
                'input' => $sent['json'],
                'output' => $answer['json'],
                'trimmed' => $sent['trimmed'] || $answer['trimmed'],
                'truncated' => $sent['truncated'] || $answer['truncated'],
            ]);
        } catch (QueryException $e) {
            // Its message holds the SQL with both bodies, which the log file would keep. The cause says what failed.
            throw new RuntimeException('Activity entry not written', previous: $e->getPrevious());
        }
    }
}
