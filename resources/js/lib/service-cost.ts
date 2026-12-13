// The Service form's money arithmetic, in integers: thousandths of a euro, rounded half up.
// The editor repeats Service::productsCost and Service::labourCost on purpose (both use
// intdiv(x + half, divisor)), so keep the formulas identical.

export type CostLine = {
    product_id: number | '';
    quantity: string;
};

export type CostProduct = {
    id: number;
    cost_per_unit: number; // thousandths of a euro per base unit
};

// Typed euros or quantities (comma or dot, up to three decimals) as thousandths.
export function parseThousandths(typed: string): number | null {
    const match = /^(\d{1,9})(?:[.,](\d{1,3}))?$/.exec(typed.trim());

    return match ? Number(match[1]) * 1000 + Number((match[2] ?? '').padEnd(3, '0')) : null;
}

// Sum of the lines' cost: quantity times cost per unit, rounded half up per line.
// A line with no product, or a quantity that does not parse, adds nothing.
export function productsCost(lines: CostLine[], products: CostProduct[]): number {
    return lines.reduce((sum, line) => {
        const product = products.find((p) => p.id === line.product_id);
        const quantity = parseThousandths(line.quantity);

        return product && quantity !== null ? sum + Math.floor((quantity * product.cost_per_unit + 500) / 1000) : sum;
    }, 0);
}

// Duration at the hourly rate (thousandths of a euro per hour), rounded half up.
export function labourCost(minutes: number, hourlyRate: number): number {
    return Math.floor((minutes * hourlyRate + 30) / 60);
}

// A typed price in thousandths. The server accepts at most seven whole digits.
export function parsePrice(typed: string): number | null {
    return /^\d{1,7}(?:[.,]\d{1,3})?$/.test(typed.trim()) ? parseThousandths(typed) : null;
}

// Price minus cost, or null while the price is not valid.
export function margin(price: number | null, cost: number): number | null {
    return price === null ? null : price - cost;
}
