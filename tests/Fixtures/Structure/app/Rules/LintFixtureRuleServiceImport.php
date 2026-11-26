<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Stock\StockLedgerService;

final class LintFixtureRuleServiceImport
{
    public function ledgerIsOpen(StockLedgerService $ledger): bool
    {
        return true;
    }
}
