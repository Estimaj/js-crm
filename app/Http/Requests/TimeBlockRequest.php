<?php

namespace App\Http\Requests;

use App\Concerns\TrimsToNull;
use App\Models\TimeBlock;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Creates or edits a Time block: a start and an end on one day, or whole days
 * (the date up to and including end_date). The end date applies only to
 * whole days: a timed block never spans two days.
 */
class TimeBlockRequest extends FormRequest
{
    use TrimsToNull;

    /** Only the Staff member a Time block belongs to can change it. */
    public function authorize(): bool
    {
        $block = $this->timeBlock();

        return $block === null || Gate::authorize('update', $block)->allowed();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $timed = ! $this->boolean('all_day');

        return [
            'all_day' => ['boolean'],
            'date' => ['required', 'date_format:Y-m-d'],
            // Only a whole-day block has an end date: a timed block's is never read, so it never refuses the save.
            'end_date' => $timed ? [] : ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'start_time' => [$timed ? 'required' : 'nullable', 'date_format:H:i'],
            // A timed block ends by midnight, so 24:00 is allowed and nothing later.
            'end_time' => [$timed ? 'required' : 'nullable', $timed ? $this->timedEnd(...) : 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'date' => 'data',
            'end_date' => 'data de fim',
            'start_time' => 'hora de início',
            'end_time' => 'hora de fim',
            'reason' => 'motivo',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->endsAt() <= $this->startsAt()) {
                $validator->errors()->add('end_time', 'O fim tem de ser depois do início.');

                return;
            }

            // Midnight to midnight is stored as a whole-day block, so a timed one would reopen as Dia inteiro.
            if (! $this->boolean('all_day') && $this->startsAt()->isStartOfDay() && $this->endsAt()->isStartOfDay()) {
                $validator->errors()->add('end_time', 'Das 00:00 às 24:00 é o dia inteiro: use Dia inteiro.');
            }
        }];
    }

    /** A timed end is a time of day, or 24:00 (midnight at the end of the block's day). */
    private function timedEnd(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{2}:[0-5]\d$/', $value) !== 1) {
            $fail('A hora de fim não é válida.');

            return;
        }

        if (Clock::minutes($value) > Clock::MINUTES_PER_DAY) {
            $fail('O fim não pode passar da meia-noite.');
        }
    }

    public function timeBlock(): ?TimeBlock
    {
        $block = $this->route('timeBlock');

        return $block instanceof TimeBlock ? $block : null;
    }

    public function startsAt(): CarbonImmutable
    {
        $time = $this->boolean('all_day') ? '00:00' : $this->string('start_time')->toString();

        return $this->moment($this->string('date')->toString(), $time);
    }

    public function endsAt(): CarbonImmutable
    {
        $date = $this->string('date')->toString();

        if ($this->boolean('all_day')) {
            $last = $this->filled('end_date') ? $this->string('end_date')->toString() : $date;

            return $this->moment($last, '00:00')->addDay();
        }

        // A timed block stays on its day, so end_date is not read. 24:00 is the next midnight.
        $end = $this->string('end_time')->toString();

        return $end === '24:00' ? $this->moment($date, '00:00')->addDay() : $this->moment($date, $end);
    }

    public function reason(): ?string
    {
        return $this->nullableText('reason');
    }

    private function moment(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, config('app.timezone'))->setSecond(0);
    }
}
