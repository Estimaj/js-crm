<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Stock\StockLedger;

final class LintFixtureModelServiceImport
{
    public function ledger(StockLedger $ledger): void {}
}
