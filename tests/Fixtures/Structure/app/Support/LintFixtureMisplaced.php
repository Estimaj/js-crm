<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\SortedMiddleware;
use Illuminate\Support\ServiceProvider;

// Each declaration below belongs in another folder. They share one file, so the
// breach rows in StructureLintTest all name this path.

enum LintFixtureMisplacedEnum: string
{
    case Open = 'open';
}

final class LintFixtureMisplacedMiddleware extends SortedMiddleware {}

final class LintFixtureMisplacedModel extends Model {}

final class LintFixtureMisplacedPolicy {}

final class LintFixtureMisplacedProvider extends ServiceProvider {}

final class LintFixtureMisplacedRequest extends FormRequest {}

final class LintFixtureMisplacedRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void {}
}

trait LintFixtureMisplacedTrait {}
