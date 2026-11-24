<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Http\Requests\LintFixtureGoodRequest;

trait LintFixtureConcernHttpImport
{
    public function current(LintFixtureGoodRequest $request): void {}
}
