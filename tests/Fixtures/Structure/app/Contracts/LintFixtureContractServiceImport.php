<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Stock\StockLedger;

interface LintFixtureContractServiceImport
{
    public function ledger(): StockLedger;
}
