<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Payment;
use App\Support\Format;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Records a Payment towards an Appointment. Only the Staff member who booked
 * the Appointment can, and not for more than the Outstanding balance.
 */
class PaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $appointment = $this->route('marcacao');

        return $appointment instanceof Appointment && $appointment->user_id === $this->user()?->id;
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
        return [
            'amount' => ['required', 'string', 'regex:/^\d{1,7}([.,]\d{1,3})?$/'],
            'method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['amount' => 'valor', 'method' => 'método', 'received_on' => 'data de recebimento'];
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

            $appointment = $this->route('marcacao');
            $amount = $this->amount();

            if (! $appointment instanceof Appointment || $amount === null) {
                return;
            }

            if ($amount <= 0) {
                $validator->errors()->add('amount', 'O valor tem de ser maior que zero.');
            } elseif ($amount > $appointment->outstandingBalance()) {
                $validator->errors()->add('amount', 'O valor excede o saldo em dívida ('.Format::money(max(0, $appointment->outstandingBalance())).').');
            }
        }];
    }

    public function amount(): ?int
    {
        return Format::parseThousandths($this->string('amount')->toString());
    }
}
