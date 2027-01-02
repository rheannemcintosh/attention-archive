import type { RoughDate } from '@/lib/roughDate';
import { formatRoughDate } from '@/lib/roughDate';

export type MediaStatus = 'planned' | 'started' | 'finished' | 'dropped';

/**
 * Where the user is with something, and when they started it and finished or
 * dropped it. A date is null when it was never given.
 */
export type StatusDetails = {
    value: MediaStatus;
    started: RoughDate | null;
    finished: RoughDate | null;
};

export const statusLabels: Record<MediaStatus, string> = {
    planned: 'Not started',
    started: 'Watching',
    finished: 'Finished',
    dropped: 'Dropped',
};

/**
 * The known dates for reading, such as "Started June 2019 · Finished 2020".
 */
export function describeDates(status: StatusDetails): string {
    const started = status.started && formatRoughDate(status.started);
    const finished = status.finished && formatRoughDate(status.finished);

    return [
        started && `Started ${started}`,
        finished &&
            `${status.value === 'dropped' ? 'Dropped' : 'Finished'} ${finished}`,
    ]
        .filter(Boolean)
        .join(' · ');
}
