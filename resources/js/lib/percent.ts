const oneDecimal = new Intl.NumberFormat('pt-PT', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
    // A share that rounds to zero prints as "0,0%", never "-0,0%".
    signDisplay: 'negative',
});

/** A share of revenue as a percentage: 40.2 is "40,2%", -39.2 is "-39,2%", and null (revenue is zero) is "—". */
export function formatPercent(value: number | null): string {
    return value === null ? '—' : `${oneDecimal.format(value)}%`;
}

/**
 * How much of its track a share's bar fills, from 0 to 100: the share itself, capped at 100. A share above 100
 * (costs larger than revenue) fills the track and its printed number says how far over it is. Null when no bar
 * shows: there is no share, or it is zero or negative.
 */
export function shareBarWidth(value: number | null): number | null {
    return value === null || value <= 0 ? null : Math.min(value, 100);
}
