<?php

declare(strict_types=1);

namespace App\Policies;

use App\Http\Requests\LintFixtureGoodRequest;

final class LintFixturePolicyHttpImport
{
    public function allows(LintFixtureGoodRequest $request): bool
    {
        return true;
    }
}
