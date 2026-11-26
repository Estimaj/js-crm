<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Stock\StockLedgerService;

enum LintFixtureEnumImport: string
{
    case Open = 'open';

    public static function fromLedger(StockLedgerService $ledger): self
    {
        return self::Open;
    }
}
