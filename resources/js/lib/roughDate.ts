export type DatePrecision = 'day' | 'month' | 'year' | 'unknown';

/**
 * A date known to the day, the month, the year, or not at all. A month or
 * year is held as the first day of that period, as the server sends it.
 */
export type RoughDate = {
    precision: DatePrecision;
    date: string | null;
};

/**
 * Today in the browser's own time zone, as YYYY-MM-DD.
 */
export function today(): string {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

const dayFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeZone: 'UTC',
});

const monthFormat = new Intl.DateTimeFormat(undefined, {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

/**
 * A rough date for reading, such as 12 Jun 2019, June 2019 or 2015, or null
 * when the date is unknown.
 */
export function formatRoughDate(value: RoughDate): string | null {
    if (value.date === null || value.precision === 'unknown') {
        return null;
    }

    const date = new Date(`${value.date}T00:00:00Z`);

    switch (value.precision) {
        case 'day':
            return dayFormat.format(date);
        case 'month':
            return monthFormat.format(date);
        case 'year':
            return String(date.getUTCFullYear());
    }
}
