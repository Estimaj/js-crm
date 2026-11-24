<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TrimsToNull;
use App\Models\Appointment;
use App\Models\Service;
use App\Rules\MoneyFormat;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Books a new Appointment (an existing Client or a new one created on the way)
 * or edits one. Price and duration are optional when booking: they then come
 * from the Service.
 */
class AppointmentRequest extends FormRequest
{
    use TrimsToNull;

    public const DAY_START = '05:00';

    /** Only the Staff member who booked an Appointment can edit it. */
    public function authorize(): bool
    {
        $appointment = $this->appointment();

        return $appointment === null || Gate::authorize('update', $appointment)->allowed();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $appointment = $this->appointment();
        $required = $appointment ? 'required' : 'nullable';

        return [
            'client_id' => $appointment
                ? ['prohibited']
                : ['nullable', 'integer', 'required_without:new_client_name', Rule::exists('clients', 'id')->whereNull('deleted_at')],
            'new_client_name' => $appointment ? ['prohibited'] : ['nullable', 'string', 'max:255', 'required_without:client_id'],
            'new_client_phone' => $appointment ? ['prohibited'] : ['nullable', 'string', 'max:30'],
            // An Appointment keeps its own archived Service.
            'service_id' => ['required', 'integer', Service::selectableExists($appointment?->service_id)],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i', 'after_or_equal:'.self::DAY_START],
            'duration_minutes' => [$required, 'integer', 'min:1', 'max:1440'],
            'price' => [$required, 'string', new MoneyFormat],
            'colour_formula' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'client_id' => 'cliente',
            'new_client_name' => 'nome do cliente',
            'new_client_phone' => 'telefone',
            'service_id' => 'serviço',
            'date' => 'data',
            'start_time' => 'hora de início',
            'duration_minutes' => 'duração',
            'price' => 'preço',
            'colour_formula' => 'fórmula de cor',
            'notes' => 'notas',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'start_time.after_or_equal' => 'A agenda começa às 05:00.',
            'client_id.required_without' => 'Escolha um cliente ou indique o nome de um novo.',
            'new_client_name.required_without' => 'Escolha um cliente ou indique o nome de um novo.',
        ];
    }

    /**
     * The Appointment has to end by midnight, so it stays on the Agenda's day.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $duration = $this->duration() ?? Service::query()->withTrashed()->find($this->integer('service_id'))?->duration_minutes;
            $startsAt = $this->startsAt();

            if ($duration !== null && $startsAt->addMinutes($duration) > $startsAt->startOfDay()->addDay()) {
                $validator->errors()->add('duration_minutes', 'A marcação tem de terminar até às 24:00.');
            }
        }];
    }

    public function appointment(): ?Appointment
    {
        $appointment = $this->route('marcacao');

        return $appointment instanceof Appointment ? $appointment : null;
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i',
            $this->string('date')->toString().' '.$this->string('start_time')->toString(),
            config('app.timezone'),
        )->setSecond(0);
    }

    /** The typed duration, or null when the Service's one applies. */
    public function duration(): ?int
    {
        return $this->filled('duration_minutes') ? $this->integer('duration_minutes') : null;
    }

    /** The typed price in thousandths, or null when the Service's one applies. */
    public function price(): ?int
    {
        return $this->filled('price') ? Format::parseThousandths($this->string('price')->toString()) : null;
    }
}
