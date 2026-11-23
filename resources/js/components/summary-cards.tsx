export interface SummaryItem {
    label: string;
    value: string;
    note?: string;
}

/** The row of three cards at the top of list pages: uppercase label, serif value, small note. */
export function SummaryCards({ items }: { items: SummaryItem[] }) {
    return (
        <div className="mb-4 grid grid-cols-3 gap-2 md:gap-3">
            {items.map((item) => (
                <div
                    key={item.label}
                    className="bg-card flex min-h-[96px] flex-col items-start justify-center rounded-[9px] border border-[#ece7e1] px-3 py-3 md:px-4"
                >
                    <span className="text-muted-foreground text-[11px] font-bold tracking-[0.08em] uppercase">{item.label}</span>
                    <strong className="mt-2 font-serif text-xl font-medium text-[#483a31] md:text-[26px]">{item.value}</strong>
                    {item.note && <small className="text-muted-foreground mt-1 text-xs">{item.note}</small>}
                </div>
            ))}
        </div>
    );
}
