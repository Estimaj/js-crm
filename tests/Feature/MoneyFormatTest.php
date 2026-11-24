<?php

namespace Tests\Feature;

use App\Http\Requests\AppointmentRequest;
use App\Http\Requests\HourlyRateUpdateRequest;
use App\Http\Requests\PaymentRequest;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\PurchaseRequest;
use App\Http\Requests\ServiceRequest;
use App\Rules\MoneyFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoneyFormatTest extends TestCase
{
    private const FIELDS = [
        'service price' => [ServiceRequest::class, 'price'],
        'hourly rate' => [HourlyRateUpdateRequest::class, 'hourly_rate'],
        'product total cost' => [ProductRequest::class, 'total_cost'],
        'appointment price' => [AppointmentRequest::class, 'price'],
        'payment amount' => [PaymentRequest::class, 'amount'],
        'purchase total paid' => [PurchaseRequest::class, 'lines.*.total_paid'],
    ];

    private const INVALID = [
        'text' => 'abc',
        'negative' => '-5',
        'too many decimals' => '1,2345',
        'thousands separator' => '1.000,50',
        'blank' => '',
    ];

    /** @return array<string, array{class-string<FormRequest>, string, string}> */
    public static function invalidMoneyOnEveryField(): array
    {
        $cases = [];

        foreach (self::FIELDS as $fieldName => [$request, $field]) {
            foreach (self::INVALID as $valueName => $value) {
                $cases["$fieldName: $valueName"] = [$request, $field, $value];
            }
        }

        return $cases;
    }

    /** @return array<string, array{class-string<FormRequest>, string}> */
    public static function fields(): array
    {
        return self::FIELDS;
    }

    #[DataProvider('invalidMoneyOnEveryField')]
    public function test_invalid_money_is_rejected(string $request, string $field, string $value): void
    {
        $rule = $this->moneyRule($request, $field);

        $this->assertTrue(Validator::make(['value' => $value], ['value' => ['required', 'string', $rule]])->fails());
    }

    #[DataProvider('fields')]
    public function test_valid_money_is_accepted(string $request, string $field): void
    {
        $rule = $this->moneyRule($request, $field);

        foreach (['10', '10,5', '10.50', '0,125'] as $value) {
            // Zero is refused only where the request disallows it; these are all above zero.
            $this->assertFalse(Validator::make(['value' => $value], ['value' => ['string', $rule]])->fails(), $value);
        }
    }

    /** @param class-string<FormRequest> $request */
    private function moneyRule(string $request, string $field): MoneyFormat
    {
        $rules = (new $request)->rules()[$field] ?? [];

        foreach ($rules as $rule) {
            if ($rule instanceof MoneyFormat) {
                return $rule;
            }
        }

        $this->fail("$request does not validate $field with MoneyFormat");
    }
}
