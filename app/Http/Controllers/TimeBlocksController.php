<?php

namespace App\Http\Controllers;

use App\Http\Requests\TimeBlockRequest;
use App\Models\TimeBlock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The logged-in Staff member's own Time blocks, shown in the Agenda.
 */
class TimeBlocksController extends Controller
{
    public function store(TimeBlockRequest $request): RedirectResponse
    {
        TimeBlock::query()->create([
            'user_id' => $request->user()->id,
            'starts_at' => $request->startsAt(),
            'ends_at' => $request->endsAt(),
            'reason' => $request->reason(),
        ]);

        return back();
    }

    public function update(TimeBlockRequest $request, TimeBlock $bloqueio): RedirectResponse
    {
        $bloqueio->update([
            'starts_at' => $request->startsAt(),
            'ends_at' => $request->endsAt(),
            'reason' => $request->reason(),
        ]);

        return back();
    }

    public function destroy(TimeBlock $bloqueio): RedirectResponse
    {
        Gate::authorize('delete', $bloqueio);

        $bloqueio->delete();

        return back();
    }
}
