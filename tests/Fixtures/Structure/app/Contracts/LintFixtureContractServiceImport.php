<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Stock\StockLedgerService;

interface LintFixtureContractServiceImport
{
    public function ledger(): StockLedgerService;
}
