/** Every day ends at midnight, whatever its start. */
export const DAY_END = 24 * 60;
export const PX_PER_MINUTE = 1.2;
export const SLOT_SIZES = [15, 30, 60];
export const SLOT_KEY = 'appointments.slot-minutes';

export function clock(minutes: number): string {
    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

export function duration(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    if (hours === 0) {
        return `${rest}min`;
    }

    return rest === 0 ? `${hours}h` : `${hours}h ${rest}min`;
}

export function shiftDate(date: string, days: number): string {
    const shifted = new Date(`${date}T00:00:00Z`);
    shifted.setUTCDate(shifted.getUTCDate() + days);

    return shifted.toISOString().slice(0, 10);
}

/** The remembered slot size, or 30 when nothing valid is stored or the read throws. */
export function readSlot(read: () => string | null): number {
    try {
        const stored = Number(read());
        return SLOT_SIZES.includes(stored) ? stored : 30;
    } catch {
        return 30;
    }
}

/** The minutes a grid shows, from its start (sent by the server) to midnight. */
export function gridMinutes(gridStart: number): number {
    return DAY_END - gridStart;
}

/** The whole hours a grid labels: each one after its start, up to 23:00. */
export function gridHours(gridStart: number): number[] {
    const first = Math.floor(gridStart / 60) + 1;

    return Array.from({ length: Math.max(0, DAY_END / 60 - first) }, (_, i) => first + i);
}

/**
 * The click targets of a grid: the first one starts at the grid's start, and every later one on a multiple of the slot, so times and hour
 * lines stay aligned when the start falls between slots (the first target is then shorter than a slot).
 */
export function gridSlots(gridStart: number, slot: number): { start: number; minutes: number }[] {
    const slots: { start: number; minutes: number }[] = [];

    for (let start = gridStart; start < DAY_END; start = (Math.floor(start / slot) + 1) * slot) {
        slots.push({ start, minutes: (Math.floor(start / slot) + 1) * slot - start });
    }

    return slots;
}

// Unclipped because the server starts the grid at or before every Appointment.
export function appointmentBox(start: number, durationMinutes: number, gridStart: number): { top: number; height: number } {
    return {
        top: (start - gridStart) * PX_PER_MINUTE,
        height: durationMinutes * PX_PER_MINUTE,
    };
}

/** A time block's box in pixels, clipped to the start of the grid. */
export function blockBox(start: number, durationMinutes: number, gridStart: number): { top: number; height: number } {
    return {
        top: Math.max(0, start - gridStart) * PX_PER_MINUTE,
        height: Math.max(0, durationMinutes - Math.max(0, gridStart - start)) * PX_PER_MINUTE,
    };
}

/**
 * A time block's range as its label shows it. A block that runs to midnight ends at 23:59, the latest time the form can hold,
 * so the label matches the Fim in the form. Its box still reaches the bottom of the grid.
 */
export function blockRange(start: number, durationMinutes: number): string {
    return `${clock(start)}–${clock(Math.min(start + durationMinutes, DAY_END - 1))}`;
}
