/**
 * The control that has focus now, for giving focus back once a dialog closes. A control inside a row menu is gone by then,
 * so that case gives the menu's own button, which Radix names in the menu's `aria-labelledby`.
 */
export function openerOf(): HTMLElement | null {
    const active = document.activeElement;

    if (!(active instanceof HTMLElement)) {
        return null;
    }

    const triggerId = active.closest('[role="menu"]')?.getAttribute('aria-labelledby');

    return (triggerId ? document.getElementById(triggerId) : null) ?? active;
}

/**
 * Whether a dialog window is on the page. It looks for the slot `DialogContent` sets, not `role="dialog"`: an open popover, such as the
 * date picker, has that role too.
 */
export function hasOpenDialog(): boolean {
    return document.querySelector('[data-slot="dialog-content"]') !== null;
}

let pageOpener: HTMLElement | null = null;

/**
 * The control on the page that a dialog being opened should give focus back to. A dialog that takes the place of another
 * (the Linked expense offer after the Obligation form, the next Appointment after "+ Adicionar serviço") keeps the first one's opener.
 */
export function dialogOpener(): HTMLElement | null {
    if (!hasOpenDialog()) {
        pageOpener = openerOf();
    }

    return pageOpener;
}
