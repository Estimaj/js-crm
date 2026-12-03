<?php

namespace App\Support;

use App\Enums\QuantityUnit;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Display formatting for values stored in thousandths (ADR 0002), in European
 * Portuguese: 1.234,50 €, DD/MM/YYYY and 1,5 kg.
 */
final class Format
{
    /**
     * Money in thousandths of a euro, shown to the cent (rounded half up).
     */
    public static function money(int $thousandths): string
    {
        $cents = intdiv(abs($thousandths) + 5, 10);
        $sign = $thousandths < 0 && $cents > 0 ? '-' : '';

        return $sign
            .number_format(intdiv($cents, 100), 0, ',', '.')
            .','.sprintf('%02d', $cents % 100)
            ."\u{00A0}€";
    }

    /**
     * Thousandths rounded to the cent (half away from zero), still in thousandths.
     */
    public static function roundToCent(int $thousandths): int
    {
        return ($thousandths < 0 ? -1 : 1) * intdiv(abs($thousandths) + 5, 10) * 10;
    }

    /**
     * A duration in minutes: 45min, 1h and 1h 15min.
     */
    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => $rest.'min',
            $rest === 0 => $hours.'h',
            default => $hours.'h '.$rest.'min',
        };
    }

    /**
     * A quantity in thousandths of its base unit, shown in the largest readable
     * unit: 1_500_000 g is 1,5 kg and 6_000 ml is 6 ml.
     */
    public static function quantity(int $thousandths, QuantityUnit $unit): string
    {
        $larger = $unit->largerLabel();

        if ($larger !== null && abs($thousandths) >= 1_000_000) {
            return self::thousandthsToDecimal(self::roundedDivide($thousandths, 1000))."\u{00A0}".$larger;
        }

        return self::thousandthsToDecimal($thousandths)."\u{00A0}".$unit->label();
    }

    /**
     * Money per unit of a Product, shown to the thousandth only when needed:
     * 0,10 €/ml and 0,333 €/g.
     */
    public static function unitCost(int $thousandths, QuantityUnit $unit): string
    {
        return self::moneyInput($thousandths)."\u{00A0}€/".$unit->label();
    }

    /**
     * Money as typed in a form: two decimals, a third only when needed.
     */
    public static function moneyInput(int $thousandths): string
    {
        $fraction = rtrim(sprintf('%03d', $thousandths % 1000), '0');

        return intdiv($thousandths, 1000).','.str_pad($fraction, 2, '0');
    }

    /**
     * A euro or quantity typed by Staff (whole or up to three decimals, comma
     * or dot) as thousandths, or null when it is not in that form.
     */
    public static function parseThousandths(string $typed): ?int
    {
        $typed = str_replace(',', '.', trim($typed));

        if (! preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', $typed, $matches)) {
            return null;
        }

        return (int) $matches[1] * 1000 + (int) str_pad($matches[2] ?? '', 3, '0');
    }

    /**
     * A date as DD/MM/YYYY in the application's timezone (Europe/Lisbon).
     */
    public static function date(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone(config('app.timezone')))
            ->format('d/m/Y');
    }

    /**
     * Divides and rounds half away from zero.
     */
    private static function roundedDivide(int $value, int $divisor): int
    {
        return ($value < 0 ? -1 : 1) * intdiv(abs($value) + intdiv($divisor, 2), $divisor);
    }

    /**
     * Thousandths as a decimal with a comma, dots between thousands and no
     * trailing zeros.
     */
    public static function thousandthsToDecimal(int $value): string
    {
        $abs = abs($value);
        $whole = number_format(intdiv($abs, 1000), 0, ',', '.');
        $fraction = rtrim(sprintf('%03d', $abs % 1000), '0');

        return ($value < 0 ? '-' : '').$whole.($fraction === '' ? '' : ','.$fraction);
    }
}
