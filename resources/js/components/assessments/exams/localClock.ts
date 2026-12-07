/** The two ends of a sitting's window, held as the wall times a datetime-local field shows. */
export type ExamWindowBounds = { opens: string; closes: string };

function twoDigits(value: number): string {
    return String(value).padStart(2, '0');
}

/** A stored instant said on the reader's own clock, as a datetime-local value. */
export function localValue(instant: string): string {
    const date = new Date(instant);
    if (instant === '' || Number.isNaN(date.getTime())) {
        return '';
    }

    const day = `${date.getFullYear()}-${twoDigits(date.getMonth() + 1)}-${twoDigits(date.getDate())}`;
    const time = `${twoDigits(date.getHours())}:${twoDigits(date.getMinutes())}`;

    return `${day}T${time}`;
}

/** The wall time a reader entered, read in the browser's zone, as the instant the form posts. */
export function postedInstant(local: string): string {
    const date = new Date(local);
    if (local === '' || Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toISOString();
}

/** The same wall time some seconds later, which is how a copied window length is carried over. */
export function shiftLocal(local: string, seconds: number): string {
    const date = new Date(local);
    if (local === '' || Number.isNaN(date.getTime())) {
        return '';
    }

    return localValue(new Date(date.getTime() + seconds * 1000).toISOString());
}
