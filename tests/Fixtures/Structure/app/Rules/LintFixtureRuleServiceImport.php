<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Stock\StockLedger;

final class LintFixtureRuleServiceImport
{
    public function ledgerIsOpen(StockLedger $ledger): bool
    {
        return true;
    }
}
