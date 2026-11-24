<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class LintFixtureMisplacedRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void {}
}
