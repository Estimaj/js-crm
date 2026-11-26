<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The period a page shows, read from the `start` and `end` query-string dates
 * (Y-m-d). With neither, the period is the current month.
 */
class DateRangeRequest extends FormRequest
{
    /**
     * Both dates valid Y-m-d days, and the end not before the start.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'start' => ['nullable', 'required_with:end', 'date_format:Y-m-d'],
            'end' => ['nullable', 'required_with:start', 'date_format:Y-m-d', 'after_or_equal:start'],
        ];
    }

    public function start(): CarbonImmutable
    {
        $start = $this->validated('start');

        return $start === null
            ? CarbonImmutable::now()->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m-d', $start);
    }

    public function end(): CarbonImmutable
    {
        $end = $this->validated('end');

        return $end === null
            ? CarbonImmutable::now()->endOfMonth()->startOfDay()
            : CarbonImmutable::createFromFormat('!Y-m-d', $end);
    }
}
