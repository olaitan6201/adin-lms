import type { IntegrityPolicy } from '@/types/student/exams';

/**
 * The shapes WS-H puts on the wire for webcam frames.
 *
 * Keys mirror the server exactly: `snapshot` comes from `ExamSessionController::show()` and each row's
 * `snapshots` from `ExamIntegrityController::candidates()`. Nothing here derives a verdict, a score or a
 * label — a frame is a picture with a time and a size, and only a reader who can mark the paper is handed
 * either of these lists.
 */

/**
 * One stored frame as the invigilation desk lists it, newest first and capped by the server.
 *
 * `url` is the private read route, which needs `mark` and answers `no-store`; `bytes` is what the platform
 * wrote, not what the browser held.
 */
export interface ProctorFrame {
    id: string;
    at: string;
    url: string;
    bytes: number;
}

/**
 * What this sitting asked this page to do with a camera, read from the payload and never from the page.
 *
 * `armed` is the lecturer's `record_snapshots` switch: false means the sitting records no frames and this
 * page must not open a camera at all. `intervalSeconds` and `retentionDays` are the hall's own numbers, and
 * the disclosure quotes them so a candidate is told what actually runs rather than a promise someone typed.
 */
export interface SnapshotSettings {
    armed: boolean;
    intervalSeconds: number;
    retentionDays: number;
    uploadUrl: string;
}

/**
 * One candidate row of the invigilation desk, from `ExamIntegrityController::candidates()`.
 *
 * `snapshots` is the same capped, newest-first list the desk prints; an empty list means the device sent
 * nothing, which is a different fact from a sitting that never armed the camera — the desk states the two
 * apart so a reader never reads silence as evasion.
 */
export interface IntegrityCandidate {
    attempt: string;
    learner: string;
    ordinal: number;
    state: string;
    violations: number;
    accepted: boolean;
    snapshots: ProctorFrame[];
}

/**
 * The desk's own conditions, which are the paper's plus the camera switch `Examination::readLockdown()`
 * writes. Absent until that column lands, and an absent switch is an off one: the desk says nothing was armed
 * rather than inventing a schedule.
 */
export type IntegrityDeskPolicy = IntegrityPolicy & { record_snapshots?: boolean };
