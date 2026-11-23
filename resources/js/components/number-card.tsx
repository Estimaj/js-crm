import { cn } from '@/lib/utils';
import { ArrowDown, ArrowUp, type LucideIcon } from 'lucide-react';

/**
 * The change against the previous period, as a percentage: green up, red down.
 * `null` means the previous period is zero, so there is nothing to compare: "—".
 */
export function ChangePill({ change }: { change: number | null }) {
    if (change === null || change === 0) {
        return <span className="rounded bg-[#f4eee8] px-1.5 py-0.5 text-xs font-semibold text-[#7b5f46]">{change === 0 ? '0%' : '—'}</span>;
    }

    const up = change > 0;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 text-xs font-semibold',
                up ? 'bg-[#eff5ef] text-[#4f6b4e]' : 'bg-[#f8eeeb] text-[#9a4a3e]',
            )}
        >
            {up ? <ArrowUp className="size-3" /> : <ArrowDown className="size-3" />}
            {Math.abs(change)}%
        </span>
    );
}

/** A figure with an icon tile, a label, a footer line and, optionally, the change against the previous period. */
export function NumberCard({
    icon: Icon,
    label,
    value,
    footer,
    change,
}: {
    icon: LucideIcon;
    label: string;
    value: string;
    footer?: string;
    /** Omit for no pill, `null` for "—". */
    change?: number | null;
}) {
    return (
        <div className="bg-card flex min-h-[126px] flex-col rounded-[10px] border border-[#ece7e1] p-4 shadow-[0_2px_6px_rgba(55,35,21,0.02)]">
            <div className="mb-3 flex items-center justify-between">
                <span className="grid size-[30px] place-items-center rounded-lg border border-[#eee8e1] bg-[#f8f5f1] text-[#796250]">
                    <Icon className="size-4" />
                </span>
            </div>
            <span className="text-muted-foreground text-xs">{label}</span>
            <span className="mt-1 text-[24px] font-semibold tracking-[-0.02em] text-[#40332b]">{value}</span>
            {(footer || change !== undefined) && (
                <div className="text-muted-foreground mt-1.5 flex items-center gap-1.5 text-xs">
                    {change !== undefined && <ChangePill change={change} />}
                    {footer}
                </div>
            )}
        </div>
    );
}
