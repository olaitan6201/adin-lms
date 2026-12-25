import { examDatabase } from './exam-fixture';
import { randomUUID } from 'node:crypto';

export const DEMO_OFFERING = 'DEMO-CSC101-2026-1';

/** DemoCampusSeeder fixes these identities, so the write flows assert against them instead of guessing. */
export const DEMO_COURSE_CODE = 'DEMO-CSC101';

export const DEMO_COURSE_TITLE = 'Introduction to Computing';

export const AUDIT_CREATED = 'organisation.created';

export const AUDIT_CORRECTED = 'organisation.corrected';

export const AUDIT_IMPORTED = 'organisation.imported';

export const AUDIT_ATTENDANCE = 'attendance.recorded';

export function dbAll(sql: string, ...args: unknown[]): Record<string, unknown>[] {
    const db = examDatabase();
    try {
        return db.prepare(sql).all(...(args as never[])) as Record<string, unknown>[];
    } finally {
        db.close();
    }
}

export function dbDo(sql: string, ...args: unknown[]) {
    const db = examDatabase();
    try {
        db.prepare(sql).run(...(args as never[]));
    } finally {
        db.close();
    }
}

export function one(sql: string, ...args: unknown[]): string | null {
    const rows = dbAll(sql, ...args);
    if (rows.length === 0) {
        return null;
    }

    return String(Object.values(rows[0])[0]);
}

export function count(sql: string, ...args: unknown[]): number {
    const rows = dbAll(sql, ...args);

    return Number(Object.values(rows[0] ?? { total: 0 })[0]);
}

export function demoOfferingId(): string {
    return one('select id from offerings where external_offering_id = ?', DEMO_OFFERING)!;
}

export type Learner = { id: string; name: string };

/** Registered learners of the demo offering, using the same join ClassRoster::participants makes. */
export function demoLearners(limit = 3): Learner[] {
    return dbAll(
        `select u.id as id, u.full_name as name from enrolments e
         join students s on s.id = e.student_id join users u on u.id = s.user_id
         where e.offering_id = ? and e.status = 'registered' order by e.student_id limit ${limit}`,
        demoOfferingId(),
    ) as Learner[];
}

/** The allocated lecturer the desk signs in as, found through the join ClassRoster::staff makes. */
export function demoLecturer(): Learner {
    const [mentor] = dbAll(
        `select u.id as id, u.full_name as name from lecturers l
         join users u on u.id = l.user_id
         join teaching_allocations t on t.lecturer_id = l.id
         where l.staff_number = 'DEMO-L1' and t.offering_id = ? limit 1`,
        demoOfferingId(),
    ) as Learner[];

    return mentor;
}

/**
 * The catalogue course behind the demo offering. DemoCampusSeeder seeds DEMO-CSC101 with a
 * CurriculumCourse titled "Introduction to Computing", so a missing row here is a fixture regression.
 */
export function demoCourse(): { id: string; code: string; title: string } {
    const rows = dbAll(
        `select c.id as id, c.code as code, cc.title as title
         from offerings o
         join curriculum_courses cc on cc.id = o.curriculum_course_id
         join courses c on c.id = cc.course_id
         where o.external_offering_id = ? and cc.title is not null`,
        DEMO_OFFERING,
    ) as { id: string; code: string; title: string }[];
    if (rows.length === 0) {
        throw new Error(`Fixture gap: the demo offering ${DEMO_OFFERING} has no curriculum course with a title.`);
    }

    return rows[0];
}

/** A class this run owns, so register writes never move the seeded fixture's clock. */
export function newClass(status: 'scheduled' | 'held' | 'cancelled', offsetHours: number): string {
    const id = randomUUID();
    const sign = offsetHours >= 0 ? '+' : '-';
    const span = Math.abs(offsetHours);
    dbDo(
        `insert into classes (id, offering_id, title, status, starts_at, ends_at)
         values (?,?,?,?,datetime('now', ?),datetime('now', ?))`,
        id, demoOfferingId(), `E2E ${status} ${id.slice(0, 8)}`, status,
        `${sign}${span} hours`, `${sign}${span + 1} hours`,
    );

    return id;
}

export function dropClass(id: string) {
    dbDo('delete from attendance where class_id = ?', id);
    dbDo('delete from classes where id = ?', id);
}

/** attendance has no timestamps (DomainModel with $timestamps = false), so only recorded_at is readable. */
export function attendanceRows(session: string) {
    return dbAll(
        `select user_id, status, method, recorded_by, recorded_at from attendance
         where class_id = ? order by user_id`,
        session,
    );
}

/** ClassRegister writes one AuditLog per stored mark with details.before/after as status strings. */
export function attendanceAuditRows(session: string) {
    return dbAll(
        `select a.actor_id, a.action, json_extract(a.details,'$.after') as after,
                json_extract(a.details,'$.before') as before, json_extract(a.details,'$.reason') as reason,
                json_extract(a.details,'$.method') as method
         from audit_logs a
         where a.subject_key in (select 'attendance:'||id from attendance where class_id = ?)
         order by a.rowid`,
        session,
    );
}

export function auditRows(subjectKey: string) {
    return dbAll('select action, subject_key from audit_logs where subject_key = ?', subjectKey);
}

/**
 * Takes back a completion the demo learner earned, so a journey can be measured earning it.
 *
 * One database serves every project in a shard, and a completion is permanent: `LessonCompletion::complete`
 * returns without writing once the row carries a date (app/Services/Learning/LessonCompletion.php:33), and the
 * player then shows "Completed" in place of the control
 * (resources/js/components/student/PlayerLessonCard.tsx:38). A visit that starts after another width's visit would
 * be asserting a state the app refuses to write twice, so each journey that measures the mark clears its own first.
 */
export function clearDemoLessonProgress(email = 'ada@demo.example.test'): void {
    const lesson = one(
        `select m.id from modules m join offerings o on o.id = m.offering_id
         where o.external_offering_id = ? order by m.position limit 1`,
        DEMO_OFFERING,
    );
    if (lesson === null) {
        throw new Error(`Fixture gap: the demo offering ${DEMO_OFFERING} has no lesson to clear a mark against.`);
    }
    dbDo(
        `delete from lesson_progress where module_id = ? and enrolment_id = (
           select e.id from enrolments e
             join students s on s.id = e.student_id
             join users u on u.id = s.user_id
           where e.offering_id = ? and u.email = ?)`,
        lesson, demoOfferingId(), email,
    );
}
