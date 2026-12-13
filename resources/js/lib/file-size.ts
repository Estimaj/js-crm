const KB = 1024;

function oneDecimal(value: number): string {
    return value.toFixed(1).replace('.', ',');
}

/**
 * Format a file size for the client's Ficheiros list: bytes under 1024 as B,
 * then KB and MB with one decimal and a comma. Uploads are capped at 10 MB,
 * so there is no GB branch.
 */
export function formatSize(bytes: number): string {
    if (bytes < KB) {
        return `${bytes} B`;
    }

    // Round to one decimal first: just under 1 MB the KB value rounds up to 1024.0,
    // and that must show as MB, not as "1024,0 KB".
    const kb = Math.round((bytes / KB) * 10) / 10;

    if (kb < KB) {
        return `${oneDecimal(kb)} KB`;
    }

    return `${oneDecimal(bytes / (KB * KB))} MB`;
}
