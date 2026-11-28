<?php

namespace App\Http\Controllers;

use App\Http\Requests\TimeBlockRequest;
use App\Models\TimeBlock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The logged-in Staff member's own Time blocks, shown in the Appointments grid.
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

    public function update(TimeBlockRequest $request, TimeBlock $timeBlock): RedirectResponse
    {
        $timeBlock->update([
            'starts_at' => $request->startsAt(),
            'ends_at' => $request->endsAt(),
            'reason' => $request->reason(),
        ]);

        return back();
    }

    public function destroy(TimeBlock $timeBlock): RedirectResponse
    {
        Gate::authorize('delete', $timeBlock);

        $timeBlock->delete();

        return back();
    }
}
