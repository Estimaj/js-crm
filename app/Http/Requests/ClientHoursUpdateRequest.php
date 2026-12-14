<?php

namespace App\Http\Requests;

use App\Enums\Weekday;
use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Sets the salon's Client hours: four times, in order through the day, and the
 * weekdays the salon operates on.
 */
class ClientHoursUpdateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'opening_time' => ['required', 'date_format:H:i'],
            'lunch_start' => ['required', 'date_format:H:i'],
            'lunch_end' => ['required', 'date_format:H:i'],
            'closing_time' => ['required', 'date_format:H:i'],
            'operating_days' => ['required', 'array', 'min:1'],
            'operating_days.*' => ['integer', 'distinct', Rule::in(array_map(fn (Weekday $day) => $day->value, Weekday::cases()))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'opening_time.required' => 'Indique a abertura da manhã.',
            'lunch_start.required' => 'Indique o início do almoço.',
            'lunch_end.required' => 'Indique o fim do almoço.',
            'closing_time.required' => 'Indique a hora de fecho.',
            'opening_time.date_format' => 'A abertura da manhã tem de ser uma hora válida (HH:MM).',
            'lunch_start.date_format' => 'O início do almoço tem de ser uma hora válida (HH:MM).',
            'lunch_end.date_format' => 'O fim do almoço tem de ser uma hora válida (HH:MM).',
            'closing_time.date_format' => 'A hora de fecho tem de ser uma hora válida (HH:MM).',
            'operating_days.required' => 'Escolha pelo menos um dia de atendimento.',
            'operating_days.min' => 'Escolha pelo menos um dia de atendimento.',
            'operating_days.*.in' => 'Escolha dias da semana válidos.',
            'operating_days.*.integer' => 'Escolha dias da semana válidos.',
            'operating_days.*.distinct' => 'Cada dia só pode ser escolhido uma vez.',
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

            // Zero-padded "HH:MM" strings sort the same as the times they hold.
            if ($this->string('lunch_start')->toString() <= $this->string('opening_time')->toString()) {
                $validator->errors()->add('lunch_start', 'O início do almoço tem de ser depois da abertura.');
            } elseif ($this->string('lunch_end')->toString() <= $this->string('lunch_start')->toString()) {
                $validator->errors()->add('lunch_end', 'O fim do almoço tem de ser depois do início.');
            } elseif ($this->string('closing_time')->toString() <= $this->string('lunch_end')->toString()) {
                $validator->errors()->add('closing_time', 'O fecho tem de ser depois do fim do almoço.');
            }
        }];
    }

    /**
     * The Setting columns to write: the four times and one flag per weekday.
     *
     * @return array<string, mixed>
     */
    public function clientHours(): array
    {
        /** @var list<int|string> $chosen */
        $chosen = $this->input('operating_days', []);
        $hours = [
            'opening_time' => $this->string('opening_time')->toString(),
            'lunch_start' => $this->string('lunch_start')->toString(),
            'lunch_end' => $this->string('lunch_end')->toString(),
            'closing_time' => $this->string('closing_time')->toString(),
        ];

        foreach (Weekday::cases() as $day) {
            $hours[Setting::flag($day)] = in_array($day->value, array_map('intval', $chosen), true);
        }

        return $hours;
    }
}
