<?php

namespace App\Http\Requests;

use App\Models\TimeBlock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Creates or edits a Time block: a start and an end, or whole days (the date
 * up to and including end_date).
 */
class TimeBlockRequest extends FormRequest
{
    /** Only the Staff member a Time block belongs to can change it. */
    public function authorize(): bool
    {
        $block = $this->timeBlock();

        return $block === null || $block->user_id === $this->user()?->id;
    }

    protected function failedAuthorization(): never
    {
        throw new NotFoundHttpException;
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
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'start_time' => [$timed ? 'required' : 'nullable', 'date_format:H:i'],
            'end_time' => [$timed ? 'required' : 'nullable', 'date_format:H:i'],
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
            }
        }];
    }

    public function timeBlock(): ?TimeBlock
    {
        $block = $this->route('bloqueio');

        return $block instanceof TimeBlock ? $block : null;
    }

    public function startsAt(): CarbonImmutable
    {
        $time = $this->boolean('all_day') ? '00:00' : $this->string('start_time')->toString();

        return $this->moment($this->string('date')->toString(), $time);
    }

    public function endsAt(): CarbonImmutable
    {
        $day = $this->filled('end_date') ? $this->string('end_date')->toString() : $this->string('date')->toString();

        if ($this->boolean('all_day')) {
            return $this->moment($day, '00:00')->addDay();
        }

        return $this->moment($day, $this->string('end_time')->toString());
    }

    public function reason(): ?string
    {
        $value = trim($this->string('reason')->toString());

        return $value === '' ? null : $value;
    }

    private function moment(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, config('app.timezone'))->setSecond(0);
    }
}
