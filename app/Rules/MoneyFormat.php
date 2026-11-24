<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Euros as Staff type them: whole, or with up to three decimals (comma or dot),
 * never negative. Three decimals is the stored precision (ADR 0002: thousandths).
 */
class MoneyFormat implements ValidationRule
{
    /**
     * @param  int  $maxWholeDigits  Digits allowed before the decimal separator
     * @param  bool  $allowZero  Whether 0 (or 0,000) is accepted
     */
    public function __construct(
        private readonly int $maxWholeDigits = 7,
        private readonly bool $allowZero = true,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match($this->pattern(), $value) !== 1) {
            $fail('validation.regex')->translate();
        }
    }

    private function pattern(): string
    {
        $notZero = $this->allowZero ? '' : '(?!0+([.,]0+)?$)';

        return '/^'.$notZero.'\d{1,'.$this->maxWholeDigits.'}([.,]\d{1,3})?$/';
    }
}
