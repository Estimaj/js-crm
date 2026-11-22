<?php

namespace App\Support;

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
     * A quantity in thousandths of its base unit, shown in the largest readable
     * unit: 1_500_000 g is 1,5 kg and 6_000 ml is 6 ml.
     */
    public static function quantity(int $thousandths, QuantityUnit $unit): string
    {
        $useLarger = $unit->largerLabel() !== null && abs($thousandths) >= 1_000_000;
        $label = $useLarger ? $unit->largerLabel() : $unit->label();
        $value = $useLarger ? self::roundedDivide($thousandths, 1000) : $thousandths;

        return self::thousandthsToDecimal($value)."\u{00A0}".$label;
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
    private static function thousandthsToDecimal(int $value): string
    {
        $abs = abs($value);
        $whole = number_format(intdiv($abs, 1000), 0, ',', '.');
        $fraction = rtrim(sprintf('%03d', $abs % 1000), '0');

        return ($value < 0 ? '-' : '').$whole.($fraction === '' ? '' : ','.$fraction);
    }
}
