/**
 * The lecturer's own availability desk: the times they published, the asks waiting on an answer and the
 * meetings they are keeping.
 *
 * The two row shapes are the booking wire contract the learner's board reads too, so they are imported from
 * `types/student/bookings` rather than restated — one resource, one typed row. What differs is the view:
 * `AvailabilityDesk::build` passes `managed`, which names the learner instead of the lecturer and swaps the
 * ask endpoint for the take-down and answer endpoints. `cancelled` is absent from the answers this desk may
 * send because `DecideBookingRequest` refuses it: a learner gives their own seat back, and a lecturer who
 * cannot keep a time takes the slot down.
 */

import type {
    BookingRow,
    BookingSlotRow,
    BookingState,
} from '@/types/student/bookings';

/** `PublishSlotsRequest`: the lengths a slot may hold, in minutes. */
export const publishDurations = [15, 30, 45, 60, 90] as const;

/** `PublishSlotsRequest::rules` — the widest seat count, the most times one publish may carry. */
export const publishCapacityMax = 20;
export const publishTimesMax = 12;

/** `PublishSlotsRequest::rules` — the note caps the writer persists. */
export const briefMax = 4000;
export const decisionNoteMax = 500;

/** Wire values of the `MeetingProvider` cases `PublishSlotsRequest::PROVIDERS` allows. */
export type DeskProvider = 'custom' | 'jitsi' | 'meet' | 'zoom';

/** `MeetingProvider::cases()` less `Daily`, which is a classroom room and never a booking one. */
export const meetingProviders: readonly { value: DeskProvider; label: string; linked: boolean }[] = [
    { value: 'jitsi', label: 'Jitsi', linked: false },
    { value: 'meet', label: 'Google Meet', linked: true },
    { value: 'zoom', label: 'Zoom', linked: true },
    { value: 'custom', label: 'Custom link', linked: true },
];

/** The offered time as its owner reads it: no name repeated back, and the take-down endpoint instead of the ask. */
export type ManagedSlotRow = BookingSlotRow & {
    lecturer: null;
    department: null;
    requestUrl: null;
    withdrawUrl: string;
};

/** The four answers `DecideBookingRequest` accepts, in the order a lecturer reads them. */
export type DeskDecision = Extract<BookingState, 'confirmed' | 'declined' | 'completed' | 'no_show'>;

/** A booking on the staff desk: the learner is named, the answer endpoint is present, the cancel one is not. */
export type ManagedBookingRow = BookingRow & {
    /** The staff record the answer was filed under, which only this view is given. */
    decidedBy: string | null;
    decideUrl: string;
    cancelUrl: null;
};

/** `AvailabilityDesk::requests` — everything still unasked-and-answered, in arrival order. */
export type DeskRequestRow = ManagedBookingRow & {
    state: 'requested';
};

/** `AvailabilityDesk::agenda` — the accepted meetings and how the recent ones ended. */
export type DeskAgendaRow = ManagedBookingRow & {
    state: Extract<BookingState, 'confirmed' | 'completed' | 'no_show'>;
};

export type LecturerAvailabilityDesk = {
    slots: ManagedSlotRow[];
    requests: DeskRequestRow[];
    waiting: number;
    agenda: DeskAgendaRow[];
    /** How many of the agenda rows are still keeping their time. */
    kept: number;
    lookups: { courses: string };
    hrefs: { publish: string };
};

export type LecturerAvailabilityProps = {
    desk: LecturerAvailabilityDesk;
    /** The `status` flash the write path set on the redirect back to the desk. */
    flash: string | null;
};
