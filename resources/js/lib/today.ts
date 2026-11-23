/** Today's date in long Portuguese form, in the salon's time zone: "Segunda-feira, 23 de novembro". */
export function longDate(now: Date = new Date()): string {
    const text = new Intl.DateTimeFormat('pt-PT', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: 'Europe/Lisbon',
    }).format(now);

    return text.charAt(0).toUpperCase() + text.slice(1);
}
