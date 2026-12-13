// Money arithmetic for the service form, in integers: thousandths of a euro, rounded half up.
// It repeats Service::productsCost and Service::labourCost on purpose (both use
// intdiv(x + half, divisor)), so keep the formulas identical to the server's.

export interface CostLine {
    product_id: number | '';
    quantity: string;
}

export interface CostProduct {
    id: number;
    cost_per_unit: number; // thousandths of a euro per base unit
}

// Typed euros or quantities (comma or dot, up to three decimals) as thousandths.
export function parseThousandths(typed: string): number | null {
    const match = /^(\d{1,9})(?:[.,](\d{1,3}))?$/.exec(typed.trim());

    return match ? Number(match[1]) * 1000 + Number((match[2] ?? '').padEnd(3, '0')) : null;
}

// A typed price as thousandths. The server accepts at most seven whole digits in a price.
export function parsePrice(typed: string): number | null {
    return /^\d{1,7}(?:[.,]\d{1,3})?$/.test(typed.trim()) ? parseThousandths(typed) : null;
}

// Sum of quantity times cost per unit per line. A line with no product or an invalid quantity adds nothing.
export function productsCost(lines: CostLine[], products: CostProduct[]): number {
    return lines.reduce((sum, line) => {
        const product = products.find((p) => p.id === line.product_id);
        const quantity = parseThousandths(line.quantity);

        return product && quantity !== null ? sum + Math.floor((quantity * product.cost_per_unit + 500) / 1000) : sum;
    }, 0);
}

// Minutes times the hourly rate over 60. Anything but whole minutes counts as zero.
export function labourCost(minutes: string, hourlyRate: number): number {
    const whole = /^\d+$/.test(minutes) ? Number(minutes) : 0;

    return Math.floor((whole * hourlyRate + 30) / 60);
}

// Price minus cost, negative when the service costs more than it sells for. Null when the price is invalid.
export function margin(price: number | null, cost: number): number | null {
    return price === null ? null : price - cost;
}
