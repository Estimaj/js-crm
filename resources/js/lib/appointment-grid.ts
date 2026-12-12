export const FIRST_HOUR = 5;
export const LAST_HOUR = 24;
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

// Unclipped because `AppointmentRequest` rejects starts before 05:00, so update both if `FIRST_HOUR` changes.
export function appointmentBox(start: number, durationMinutes: number): { top: number; height: number } {
    return {
        top: (start - FIRST_HOUR * 60) * PX_PER_MINUTE,
        height: durationMinutes * PX_PER_MINUTE,
    };
}

/** A time block's box in pixels, clipped to the first hour of the grid. */
export function blockBox(start: number, durationMinutes: number): { top: number; height: number } {
    return {
        top: Math.max(0, start - FIRST_HOUR * 60) * PX_PER_MINUTE,
        height: Math.max(0, durationMinutes - Math.max(0, FIRST_HOUR * 60 - start)) * PX_PER_MINUTE,
    };
}
