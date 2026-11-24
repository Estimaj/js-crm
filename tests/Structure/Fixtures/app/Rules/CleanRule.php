<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\ValidationRule;

class CleanRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, \Closure $fail): void {}
}
