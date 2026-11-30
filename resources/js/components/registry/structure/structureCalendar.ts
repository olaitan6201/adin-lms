/**
 * Calendar copy for the academic structure desk.
 *
 * Session state is derived from the persisted window, never from a client-side
 * guess about the institution's academic calendar.
 */

const monthNames = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

const ordinalWords = ['First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth'];

export type SessionState = 'Active' | 'Planned' | 'Archived';

type CalendarDay = {
    day: string;
    month: string;
    year: string;
};

function calendarDay(date: string): CalendarDay | null {
    const parts = date.split('-');

    if (parts.length !== 3 || parts.some(part => !/^\d+$/.test(part))) {
        return null;
    }

    const [year, month, day] = parts;
    const named = monthNames[Number(month) - 1];

    return { year: year, month: named ?? month, day: day };
}

export function monthYear(date: string): string {
    const parts = calendarDay(date);

    return parts === null ? date : `${parts.month} ${parts.year}`;
}

export function dayMonthYear(date: string): string {
    const parts = calendarDay(date);

    return parts === null ? date : `${parts.day} ${parts.month} ${parts.year}`;
}

export function windowLabel(startsOn: string, endsOn: string): string {
    return `${monthYear(startsOn)} to ${monthYear(endsOn)}`;
}

/** The local calendar day as the ISO date the persisted windows are stored in. */
export function today(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

export function sessionState(startsOn: string, endsOn: string, currentDay = today()): SessionState {
    if (currentDay < startsOn) {
        return 'Planned';
    }

    if (currentDay > endsOn) {
        return 'Archived';
    }

    return 'Active';
}

export function semesterHeading(positions: number[]): string {
    if (positions.length === 0) {
        return 'None recorded';
    }

    const listed = positions.map(position => String(position));
    const last = listed[listed.length - 1];
    const head = listed.slice(0, -1);
    const series = head.length === 0 ? last : `${head.join(', ')} and ${last}`;

    return `${listed.length === 1 ? 'Semester' : 'Semesters'} ${series}`;
}

export function semesterWindowName(position: number): string {
    const word = ordinalWords[position - 1];

    return word === undefined ? `Semester ${position}` : `${word} semester`;
}
