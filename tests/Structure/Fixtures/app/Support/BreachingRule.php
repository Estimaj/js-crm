<?php

namespace App\Support;

use Illuminate\Contracts\Validation\ValidationRule;

class BreachingRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, \Closure $fail): void {}
}
