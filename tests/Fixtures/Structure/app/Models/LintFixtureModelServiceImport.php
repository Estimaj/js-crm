<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Stock\StockLedgerService;

final class LintFixtureModelServiceImport
{
    public function ledger(StockLedgerService $ledger): void {}
}
