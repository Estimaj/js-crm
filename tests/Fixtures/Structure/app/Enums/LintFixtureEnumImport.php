<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Stock\StockLedger;

enum LintFixtureEnumImport: string
{
    case Open = 'open';

    public static function fromLedger(StockLedger $ledger): self
    {
        return self::Open;
    }
}
