import { describe, expect, it } from 'vitest';
import { labourCost, margin, parsePrice, parseThousandths, productsCost, type CostLine } from './service-cost';

// Pairs marked "ServicesTest" repeat the figures in tests/Feature/Services/ServicesTest.php,
// so the PHP and the frontend suites pin the same numbers.

describe('parseThousandths', () => {
    it('reads whole numbers as thousandths', () => {
        expect(parseThousandths('0')).toBe(0);
        expect(parseThousandths('12')).toBe(12_000);
    });

    it('accepts a comma or a dot as the decimal separator', () => {
        expect(parseThousandths('12,5')).toBe(12_500);
        expect(parseThousandths('12.5')).toBe(12_500);
    });

    it('accepts one, two or three decimals', () => {
        expect(parseThousandths('1,5')).toBe(1_500);
        expect(parseThousandths('1,25')).toBe(1_250);
        expect(parseThousandths('1,005')).toBe(1_005);
        expect(parseThousandths('0,001')).toBe(1);
    });

    it('trims surrounding spaces', () => {
        expect(parseThousandths('  3,5  ')).toBe(3_500);
    });

    it('rejects four or more decimals', () => {
        expect(parseThousandths('1,2345')).toBeNull();
        expect(parseThousandths('1.0000')).toBeNull();
    });

    it('accepts nine whole digits and rejects ten', () => {
        expect(parseThousandths('999999999')).toBe(999_999_999_000);
        expect(parseThousandths('1000000000')).toBeNull();
    });

    it('rejects text that is not a plain number', () => {
        expect(parseThousandths('')).toBeNull();
        expect(parseThousandths('abc')).toBeNull();
        expect(parseThousandths('-1')).toBeNull();
        expect(parseThousandths('1,')).toBeNull();
        expect(parseThousandths(',5')).toBeNull();
        expect(parseThousandths('1,2,3')).toBeNull();
    });
});

describe('parsePrice', () => {
    it('reads a price like parseThousandths', () => {
        expect(parsePrice('40')).toBe(40_000);
        expect(parsePrice(' 12,5 ')).toBe(12_500);
        expect(parsePrice('12.505')).toBe(12_505);
    });

    it('accepts seven whole digits and rejects eight', () => {
        expect(parsePrice('9999999')).toBe(9_999_999_000);
        expect(parsePrice('10000000')).toBeNull();
    });

    it('rejects four or more decimals', () => {
        expect(parsePrice('1,2345')).toBeNull();
    });

    it('rejects text that is not a plain number', () => {
        expect(parsePrice('')).toBeNull();
        expect(parsePrice('abc')).toBeNull();
    });
});

describe('productsCost', () => {
    const products = [
        { id: 1, cost_per_unit: 100 }, // 100 ml for 10 €, so 0,10 €/ml
        { id: 2, cost_per_unit: 333 }, // 1 € for 3 ml, so 0,333 €/ml
    ];

    it('is zero without lines', () => {
        expect(productsCost([], products)).toBe(0);
    });

    it('multiplies the quantity by the cost per unit (ServicesTest: 30 ml at 0,10 €/ml cost 3 €)', () => {
        expect(productsCost([{ product_id: 1, quantity: '30' }], products)).toBe(3_000);
    });

    it('rounds half up (ServicesTest: 1 ml costs 333, 0,5 ml costs 167)', () => {
        expect(productsCost([{ product_id: 2, quantity: '1' }], products)).toBe(333);
        expect(productsCost([{ product_id: 2, quantity: '0,5' }], products)).toBe(167);
    });

    it('rounds an exact half up and just under a half down', () => {
        // 0,005 × 100 = 0,5 thousandths, which rounds up to 1.
        expect(productsCost([{ product_id: 1, quantity: '0,005' }], products)).toBe(1);
        // 0,004 × 100 = 0,4 thousandths, which rounds down to 0.
        expect(productsCost([{ product_id: 1, quantity: '0,004' }], products)).toBe(0);
    });

    it('sums the lines', () => {
        const lines = [
            { product_id: 1, quantity: '30' },
            { product_id: 2, quantity: '1' },
        ];

        expect(productsCost(lines, products)).toBe(3_333);
    });

    it('adds nothing for a line with no product', () => {
        expect(productsCost([{ product_id: '', quantity: '30' }], products)).toBe(0);
    });

    it('adds nothing for a line whose product is not in the list', () => {
        expect(productsCost([{ product_id: 99, quantity: '30' }], products)).toBe(0);
    });

    it('adds nothing for an invalid quantity', () => {
        expect(productsCost([{ product_id: 1, quantity: '' }], products)).toBe(0);
        expect(productsCost([{ product_id: 1, quantity: 'abc' }], products)).toBe(0);
        expect(productsCost([{ product_id: 1, quantity: '1,2345' }], products)).toBe(0);
    });

    it('still counts the valid lines next to an invalid one', () => {
        const lines: CostLine[] = [
            { product_id: 1, quantity: '30' },
            { product_id: 1, quantity: 'abc' },
            { product_id: '', quantity: '5' },
        ];

        expect(productsCost(lines, products)).toBe(3_000);
    });
});

describe('labourCost', () => {
    it('is the minutes at the hourly rate (ServicesTest: 60 min at 12 €/h cost 12 €)', () => {
        expect(labourCost('60', 12_000)).toBe(12_000);
        expect(labourCost('90', 12_000)).toBe(18_000);
    });

    it('rounds half up (ServicesTest: 1 minute at 10 €/h is 166,67 thousandths, so 167)', () => {
        expect(labourCost('1', 10_000)).toBe(167);
    });

    it('rounds an exact half up and just under a half down', () => {
        // 1 minute at 30 thousandths an hour is exactly 0,5.
        expect(labourCost('1', 30)).toBe(1);
        // 1 minute at 29 thousandths an hour is 0,483.
        expect(labourCost('1', 29)).toBe(0);
    });

    it('is zero for zero minutes or a zero rate', () => {
        expect(labourCost('0', 12_000)).toBe(0);
        expect(labourCost('60', 0)).toBe(0);
    });

    it('counts anything but whole minutes as zero', () => {
        expect(labourCost('', 12_000)).toBe(0);
        expect(labourCost('abc', 12_000)).toBe(0);
        expect(labourCost('1,5', 12_000)).toBe(0);
        expect(labourCost('-30', 12_000)).toBe(0);
    });
});

describe('margin', () => {
    it('is the price minus the cost (ServicesTest: 3 € of Products + 1,5 h at 12 €/h costs 21 €, so a 40 € price leaves 19 €)', () => {
        const cost = productsCost([{ product_id: 1, quantity: '30' }], [{ id: 1, cost_per_unit: 100 }]) + labourCost('90', 12_000);

        expect(cost).toBe(21_000);
        expect(margin(40_000, cost)).toBe(19_000);
    });

    it('is zero when the price equals the cost', () => {
        expect(margin(21_000, 21_000)).toBe(0);
    });

    it('is negative when the cost is above the price (ServicesTest: cost 30 €, price 10 €)', () => {
        expect(margin(10_000, 30_000)).toBe(-20_000);
    });

    it('is the whole price for a service with no cost', () => {
        expect(margin(10_000, 0)).toBe(10_000);
    });

    it('is null when the price is invalid', () => {
        expect(margin(parsePrice('abc'), 21_000)).toBeNull();
        expect(margin(null, 0)).toBeNull();
    });
});
