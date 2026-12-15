/**
 * The learner's booking board: the times their lecturers have offered, the seats still free on each one, and
 * the asks the learner has already filed.
 *
 * Nothing here decides who may book. `SlotBoard::build` reads the same entitlement the writer rechecks under
 * the slot's row lock, so a card can only offer a time the request endpoint would still accept. Every state
 * word, badge tone and date string is the server's own: `BookingResource` sends `label` and `tone` for a
 * booking and `BookingSlotResource` sends `date`, `time` and `until` already in the portal's zone, so this
 * contract carries no mapping and the page formats nothing a second time.
 */

/** The wire value of `App\Enums\BookingState`. The four answers a desk can make and the two it cannot. */
export type BookingState = 'requested' | 'confirmed' | 'declined' | 'cancelled' | 'completed' | 'no_show';

/** The badge tones `App\Enums\BookingState::tone()` prints, which are the tones `Badge` accepts. */
export type BookingTone = 'amber' | 'emerald' | 'rose' | 'sky' | 'slate';

/** `BookingSlotResource::offerState`: whether the board may still offer the time at all. */
export type BookingSlotState = 'open' | 'full' | 'past' | 'closed';

/** `ClassroomMeeting::view`, shared by the classroom and both booking desks. */
export type BookingMeeting = {
    provider: string | null;
    label: string;
    embeddable: boolean;
    embedUrl: string | null;
    joinUrl: string | null;
    configured: boolean;
};

/**
 * One published time. `requestUrl` and `withdrawUrl` are mutually exclusive because a slot is either shown to
 * a learner as something to ask for or to its owner as something to take down — never both in one render.
 */
export type BookingSlotRow = {
    id: string;
    topic: string;
    brief: string | null;
    /** The owning lecturer's name; null on the managed view, which is read by that lecturer. */
    lecturer: string | null;
    department: string | null;
    /** The offering's course code and title, trimmed server-side. Null when the time is course-free. */
    course: string | null;
    /** `D d M Y` in the portal's zone, already worded for reading. */
    date: string;
    /** `H:i` in the portal's zone, for the start and the end of the time. */
    time: string;
    until: string;
    duration: number;
    /** The same start instant, for a `<time>` element and for nothing else. */
    iso: string;
    capacity: number;
    seatsTaken: number;
    seatsFree: number;
    state: BookingSlotState;
    meeting: BookingMeeting | null;
    withdrawUrl: string | null;
    requestUrl: string | null;
};

/**
 * One learner's request for a time. `student` is filled only on the lecturer's desk and `lecturer` only on the
 * learner's board, because each side already knows who they are.
 */
export type BookingRow = {
    id: string;
    slotId: string;
    state: BookingState;
    /** `BookingState::label()` — the human word for the badge, e.g. `No show`. */
    label: string;
    tone: BookingTone;
    /** Whether this booking still holds a seat against the slot's capacity. */
    holdsSeat: boolean;
    purpose: string | null;
    decisionNote: string | null;
    topic: string;
    course: string | null;
    lecturer: string | null;
    /** `Name · matric`, or null where the reader is the learner. */
    student: string | null;
    date: string;
    time: string;
    until: string;
    iso: string;
    /** The answer's own timestamp, already worded for reading. */
    decidedAt: string | null;
    joinUrl: string | null;
    meeting: BookingMeeting | null;
    decideUrl: string | null;
    cancelUrl: string | null;
};

export type StudentBookingBoard = {
    slots: BookingSlotRow[];
    bookings: BookingRow[];
    /** The chosen lecturer reference, revalidated by the board: a hand-written id answers 404, not a list. */
    filter: {
        lecturer: string | null;
        label: string | null;
    };
    lookups: { lecturers: string };
    hrefs: { book: string; calendar: string };
};

export type StudentBookingsProps = {
    board: StudentBookingBoard;
    /** The `status` flash the write path set on the redirect back to the board. */
    flash: string | null;
};
